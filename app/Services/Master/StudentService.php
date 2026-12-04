<?php

namespace App\Services\Master;

use App\Models\EligibilityRecord;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\CacheKeyRegistry;
use App\Services\Finance\EligibilityService;
use App\Services\NotificationService;
use App\Services\StudentSizeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function store(array $data): Student
    {
        $bajuSize = $data['baju_size'] ?? null;
        $sepatuSize = $data['sepatu_size'] ?? null;
        unset($data['baju_size'], $data['sepatu_size']);

        if (empty($data['generation_id']) && ! empty($data['nim'])) {
            $data['generation_id'] = app(GenerationResolverService::class)
                ->resolveFromNim($data['nim'])?->id;
        }

        $student = Student::create($data);

        $this->refreshEntitlementCode($student);

        if (filled($bajuSize) || filled($sepatuSize)) {
            app(StudentSizeService::class)->saveInitialSizes($student, $bajuSize, $sepatuSize);
        }

        CacheKeyRegistry::forgetStudentCounts();

        return $student;
    }

    public function update(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $bajuSize = $data['baju_size'] ?? null;
            $sepatuSize = $data['sepatu_size'] ?? null;
            unset($data['baju_size'], $data['sepatu_size']);

            if (empty($data['generation_id']) && ! empty($data['nim'])) {
                $data['generation_id'] = app(GenerationResolverService::class)
                    ->resolveFromNim($data['nim'])?->id;
            }

            $student->update($data);

            if (filled($bajuSize) || filled($sepatuSize)) {
                app(StudentSizeService::class)->saveInitialSizes($student, $bajuSize, $sepatuSize);
            }

            if ($student->user_id) {
                $user = User::find($student->user_id);
                if ($user) {
                    $userUpdates = [];
                    if (isset($data['name'])) {
                        $userUpdates['name'] = $data['name'];
                    }
                    if (filled($data['email_kampus'] ?? null)) {
                        $userUpdates['email'] = $data['email_kampus'];
                    }
                    if (! empty($data['password'])) {
                        $userUpdates['password'] = $data['password'];
                        $userUpdates['must_change_password'] = true;
                    }
                    $shouldRevokeSessions = false;
                    if (isset($data['status'])) {
                        if (in_array($data['status'], ['non_active', 'leave'], true)) {
                            $userUpdates['is_active'] = false;
                            $userUpdates['remember_token'] = null;
                            $shouldRevokeSessions = true;
                        } elseif ($data['status'] === 'active') {
                            $userUpdates['is_active'] = true;
                        }
                    }
                    if (! empty($userUpdates)) {
                        $user->update($userUpdates);
                    }
                    if ($shouldRevokeSessions) {
                        DB::table('sessions')->where('user_id', $user->id)->delete();
                    }
                }
            }

            if (isset($data['study_program_id'], $data['generation_id'])
                || isset($data['student_level'])
                || isset($data['study_program_id'])
            ) {
                $this->refreshEntitlementCode($student);
            }

            return $student;
        });
    }

    public function destroy(Student $student): void
    {
        DB::transaction(function () use ($student) {
            $student->delete();

            if (! $student->user_id) {
                return;
            }

            $user = User::find($student->user_id);

            if (! $user) {
                return;
            }

            $user->update([
                'is_active' => false,
                'remember_token' => null,
            ]);

            DB::table('sessions')->where('user_id', $user->id)->delete();
        });

        CacheKeyRegistry::forgetStudentCounts();
    }

    public function generateAccount(Student $student): array
    {
        return DB::transaction(function () use ($student) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ($student->user_id) {
                $existingUser = User::find($student->user_id);
                if ($existingUser) {
                    return [$existingUser, null];
                }
            }

            $password = "Uniform@{$student->nim}";
            $email = $student->email_kampus ?: "{$student->nim}@temp.horizon.ac.id";
            $fallbackEmail = "{$student->nim}@temp.horizon.ac.id";

            if (User::where('email', $email)->exists()) {
                if ($email === $fallbackEmail || User::where('email', $fallbackEmail)->exists()) {
                    throw new \RuntimeException(
                        "Email {$email} sudah digunakan akun lain. Akun mahasiswa {$student->nim} dilewati."
                    );
                }

                $email = $fallbackEmail;
            }

            $user = User::create([
                'name' => $student->name,
                'email' => $email,
                'password' => $password,
                'must_change_password' => true,
            ]);

            $user->assignRole('student');

            $student->update([
                'user_id' => $user->id,
            ]);

            DB::afterCommit(function () use ($student, $password) {
                app(NotificationService::class)->sendStudentAccount($student, $password);
            });

            CacheKeyRegistry::forgetStudentCounts();

            return [$user, $password];
        });
    }

    public function resetPassword(Student $student): array
    {
        return DB::transaction(function () use ($student) {
            $password = "Uniform@{$student->nim}";

            $user = User::findOrFail($student->user_id);

            $user->update([
                'password' => $password,
                'must_change_password' => true,
            ]);

            return [$user, $password];
        });
    }

    /**
     * Return the default password only while the stored hash still matches it.
     */
    public function defaultPasswordFor(Student $student): ?string
    {
        if (! $student->user_id) {
            return null;
        }

        $user = $student->relationLoaded('user') ? $student->user : $student->user()->first();

        if (! $user) {
            return null;
        }

        $password = "Uniform@{$student->nim}";

        return Hash::check($password, $user->password) ? $password : null;
    }

    public function promoteStudents(array $ids, ?int $newGenerationId = null, ?int $newStudyProgramId = null, ?string $newPeriod = null): int
    {
        return DB::transaction(function () use ($ids, $newGenerationId, $newStudyProgramId, $newPeriod) {
            $students = Student::with('studyProgram.faculty')
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            $replacementProgram = $newStudyProgramId
                ? StudyProgram::with('faculty')->find($newStudyProgramId)
                : null;

            $groups = [];
            $entitlementCodes = [];
            $nullEntitlementIds = [];
            $promotedForEligibility = [];
            $count = 0;

            foreach ($students as $student) {
                $currentLevel = strtoupper(trim((string) ($student->student_level ?? '')));
                $currentSem = strtoupper(trim((string) ($student->current_semester ?? '')));

                $effective = $currentLevel !== '' ? $currentLevel : $currentSem;

                if ($effective === 'GRADUATED') {
                    continue;
                }

                $next = match ($effective) {
                    'Y1S1', '' => [
                        'student_level' => 'Y1S2',
                        'current_semester' => 'Y1S2',
                    ],
                    'Y1S2' => [
                        'student_level' => 'Y2S1',
                        'current_semester' => 'Y2S1',
                    ],
                    'Y2S1' => [
                        'student_level' => 'Y2S2',
                        'current_semester' => 'Y2S2',
                    ],
                    'Y2S2' => [
                        'student_level' => 'Y3S1',
                        'current_semester' => 'Y3S1',
                    ],
                    'Y3S1' => [
                        'student_level' => 'Y3S2',
                        'current_semester' => 'Y3S2',
                    ],
                    'Y3S2' => [
                        'student_level' => 'Y4S1',
                        'current_semester' => 'Y4S1',
                    ],
                    'Y4S1' => [
                        'student_level' => 'Y4S2',
                        'current_semester' => 'Y4S2',
                    ],
                    'Y4S2' => [
                        'student_level' => 'graduated',
                        'current_semester' => 'GRADUATED',
                    ],
                    default => [
                        'student_level' => 'Y1S1',
                        'current_semester' => 'Y1S1',
                    ],
                };

                $oldLevel = (string) $student->student_level;
                $oldStudyProgramId = $student->study_program_id;

                $student->student_level = $next['student_level'];
                $student->current_semester = $next['current_semester'];

                if ($next['student_level'] === 'graduated') {
                    $student->status = 'graduated';
                }

                if ($newGenerationId) {
                    $student->generation_id = $newGenerationId;
                }

                if ($newStudyProgramId) {
                    $student->study_program_id = $newStudyProgramId;

                    if ($replacementProgram) {
                        $student->setRelation('studyProgram', $replacementProgram);
                    }
                }

                $groupKey = $next['student_level'].'|'.$next['current_semester'];
                $groups[$groupKey]['student_level'] = $next['student_level'];
                $groups[$groupKey]['current_semester'] = $next['current_semester'];

                if ($next['student_level'] === 'graduated') {
                    $groups[$groupKey]['status'] = 'graduated';
                }

                $groups[$groupKey]['ids'][] = $student->id;

                $shouldRefresh = $newGenerationId || $newStudyProgramId
                    || $oldLevel !== $student->student_level
                    || $oldStudyProgramId !== $student->study_program_id;

                if ($shouldRefresh) {
                    $code = Student::generateEntitlementCode($student);

                    if ($code === null) {
                        $nullEntitlementIds[] = $student->id;
                    } else {
                        $entitlementCodes[$code][] = $student->id;
                    }
                }

                if ($next['student_level'] !== 'graduated') {
                    $promotedForEligibility[] = [
                        'student_id' => $student->id,
                        'student_level' => $next['student_level'],
                    ];
                }

                $count++;
            }

            $now = now();

            $shared = [];
            if ($newGenerationId) {
                $shared['generation_id'] = $newGenerationId;
            }
            if ($newStudyProgramId) {
                $shared['study_program_id'] = $newStudyProgramId;
            }

            foreach ($groups as $group) {
                $groupIds = $group['ids'];
                unset($group['ids']);

                Student::whereIn('id', $groupIds)->update($group + $shared + ['updated_at' => $now]);
            }

            foreach ($entitlementCodes as $code => $codeIds) {
                Student::whereIn('id', $codeIds)->update([
                    'entitlement_code' => $code,
                    'updated_at' => $now,
                ]);
            }

            if ($nullEntitlementIds !== []) {
                Student::whereIn('id', $nullEntitlementIds)->update([
                    'entitlement_code' => null,
                    'updated_at' => $now,
                ]);
            }

            // Poin 2 & Poin 18: Insert NEW eligibility record (Unpaid / Not Eligible) for new semester/SY
            // without overwriting historical paid records from previous periods.
            if ($promotedForEligibility !== []) {
                $periodKey = app(EligibilityService::class)->resolveWritePeriod($newPeriod);

                $eligibilityRows = [];

                foreach ($promotedForEligibility as $entry) {
                    $eligibilityRows[] = [
                        'student_id' => $entry['student_id'],
                        'period' => $periodKey,
                        'student_level' => $entry['student_level'],
                        'is_eligible' => false,
                        'payment_status' => 'Unpaid',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                EligibilityRecord::insertOrIgnore($eligibilityRows);
            }

            CacheKeyRegistry::forgetStudentCounts();

            return $count;
        });
    }

    public function verifyEmailKampus(Student $student, string $email): void
    {
        $emailTakenByUser = User::where('email', $email)
            ->when($student->user_id, fn ($q) => $q->where('id', '!=', $student->user_id))
            ->exists();
        $emailTakenByStudent = Student::withTrashed()
            ->where('email_kampus', $email)
            ->where('id', '!=', $student->id)
            ->exists();

        if ($emailTakenByUser || $emailTakenByStudent) {
            throw ValidationException::withMessages([
                'email_kampus' => 'Email kampus ini sudah digunakan oleh akun lain.',
            ]);
        }

        $student->update([
            'email_kampus' => $email,
            'email_verified_at' => now(),
        ]);

        if ($student->user_id) {
            $user = User::find($student->user_id);
            if ($user) {
                $user->update(['email' => $email]);
            }
        }
    }

    public function updateEmailPribadi(Student $student, string $email): void
    {
        $student->update(['email_pribadi' => $email]);
    }

    public function refreshEntitlementCode(Student $student): void
    {
        $student->load(['studyProgram.faculty']);

        $code = Student::generateEntitlementCode($student);

        $student->update(['entitlement_code' => $code]);
    }
}
