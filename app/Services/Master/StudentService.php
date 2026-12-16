<?php

namespace App\Services\Master;

use App\Models\DistributionTransaction;
use App\Models\EligibilityRecord;
use App\Models\Entitlement;
use App\Models\Student;
use App\Models\StudentSemesterHistory;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\CacheKeyRegistry;
use App\Services\EntitlementService;
use App\Services\Finance\EligibilityService;
use App\Services\NotificationService;
use App\Services\StudentSizeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function store(array $data): Student
    {
        $bajuSize = $data['baju_size'] ?? null;
        $sepatuSize = $data['sepatu_size'] ?? null;
        $isEligible = array_key_exists('is_eligible', $data) && $data['is_eligible'] !== null && $data['is_eligible'] !== ''
            ? (bool) $data['is_eligible']
            : true;
        $eligibilityPeriod = $data['eligibility_period'] ?? null;
        unset($data['baju_size'], $data['sepatu_size'], $data['is_eligible'], $data['eligibility_period']);

        if (empty($data['generation_id']) && ! empty($data['nim'])) {
            $data['generation_id'] = app(GenerationResolverService::class)
                ->resolveFromNim($data['nim'])?->id;
        }

        if (! isset($data['current_semester']) && isset($data['student_level'])) {
            $data['current_semester'] = $data['student_level'];
        }

        return DB::transaction(function () use ($data, $bajuSize, $sepatuSize, $isEligible, $eligibilityPeriod) {
            $student = Student::create($data);

            $this->refreshEntitlementCode($student);

            $period = app(EligibilityService::class)->resolveWritePeriod($eligibilityPeriod);
            $this->setEligibilityStatus($student, $isEligible, $period);
            $this->recordInitialSemesterHistory($student, $period);

            if (filled($bajuSize) || filled($sepatuSize)) {
                app(StudentSizeService::class)->saveInitialSizes($student, $bajuSize, $sepatuSize);
            }

            CacheKeyRegistry::forgetStudentCounts();

            return $student;
        });
    }

    public function update(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $student->loadMissing(['studyProgram.faculty', 'eligibilities', 'semesterHistories']);

            $bajuSize = $data['baju_size'] ?? null;
            $sepatuSize = $data['sepatu_size'] ?? null;
            $hasEligibilityInput = array_key_exists('is_eligible', $data) && $data['is_eligible'] !== null && $data['is_eligible'] !== '';
            $isEligible = $hasEligibilityInput ? (bool) $data['is_eligible'] : null;
            $eligibilityPeriod = $data['eligibility_period'] ?? null;
            unset($data['baju_size'], $data['sepatu_size'], $data['is_eligible'], $data['eligibility_period']);

            if (empty($data['generation_id']) && ! empty($data['nim'])) {
                $data['generation_id'] = app(GenerationResolverService::class)
                    ->resolveFromNim($data['nim'])?->id;
            }

            $oldLevel = $student->student_level;
            $oldStudyProgramId = $student->study_program_id;
            $oldGenerationId = $student->generation_id;
            $oldEntitlementCode = $student->entitlement_code ?: Student::generateEntitlementCode($student);
            $eligibilityService = app(EligibilityService::class);
            $fallbackPeriod = $eligibilityService->defaultPeriod() ?? $eligibilityService->resolveWritePeriod();
            $oldPeriod = $this->resolveStudentLevelPeriod($student, (string) ($oldLevel ?: 'Y1S1'), $fallbackPeriod);

            if (isset($data['student_level']) && ! array_key_exists('current_semester', $data)) {
                $data['current_semester'] = $data['student_level'];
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
                        $emailTaken = User::where('email', $data['email_kampus'])
                            ->where('id', '!=', $user->id)
                            ->exists();
                        if ($emailTaken) {
                            throw ValidationException::withMessages([
                                'email_kampus' => 'Email kampus sudah digunakan oleh akun lain.',
                            ]);
                        }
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

            $newLevel = $student->student_level;
            $levelChanged = filled($oldLevel) && filled($newLevel) && $oldLevel !== $newLevel;

            if ($levelChanged) {
                $now = now();

                StudentSemesterHistory::insertOrIgnore([[
                    'student_id' => $student->id,
                    'student_level' => $oldLevel,
                    'period' => $oldPeriod,
                    'study_program_id' => $oldStudyProgramId,
                    'generation_id' => $oldGenerationId,
                    'entitlement_code' => $oldEntitlementCode,
                    'promoted_from_level' => null,
                    'promoted_at' => $student->created_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]]);

                EligibilityRecord::where('student_id', $student->id)
                    ->where('period', $oldPeriod)
                    ->whereNull('student_level')
                    ->update(['student_level' => $oldLevel]);

                $targetPeriod = $eligibilityService->resolveWritePeriod(
                    filled($eligibilityPeriod) && $eligibilityPeriod !== $oldPeriod
                        ? $eligibilityPeriod
                        : $eligibilityService->resolveNextPeriod($oldPeriod)
                );

                StudentSemesterHistory::upsert([[
                    'student_id' => $student->id,
                    'student_level' => $newLevel,
                    'period' => $targetPeriod,
                    'study_program_id' => $student->study_program_id,
                    'generation_id' => $student->generation_id,
                    'entitlement_code' => $student->entitlement_code,
                    'promoted_from_level' => $oldLevel,
                    'promoted_at' => $now,
                    'promoted_by' => auth()->id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], ['student_id', 'student_level', 'period'], [
                    'study_program_id',
                    'generation_id',
                    'entitlement_code',
                    'promoted_from_level',
                    'promoted_at',
                    'promoted_by',
                    'updated_at',
                ]);

                if ($isEligible !== null) {
                    $this->setEligibilityStatus($student, $isEligible, $targetPeriod, $newLevel);
                } elseif ($newLevel !== 'graduated') {
                    EligibilityRecord::insertOrIgnore([[
                        'student_id' => $student->id,
                        'period' => $targetPeriod,
                        'student_level' => $newLevel,
                        'is_eligible' => false,
                        'payment_status' => 'Unpaid',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]]);
                }
            } elseif ($isEligible !== null) {
                $this->setEligibilityStatus($student, $isEligible, $eligibilityPeriod);
                $this->recordInitialSemesterHistory($student, $eligibilityPeriod);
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
        if (! $student->user_id) {
            throw new \RuntimeException('Mahasiswa belum memiliki akun login.');
        }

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
            $students = Student::with(['studyProgram.faculty', 'eligibilities', 'semesterHistories'])
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            $replacementProgram = $newStudyProgramId
                ? StudyProgram::with('faculty')->find($newStudyProgramId)
                : null;

            $eligibilityService = app(EligibilityService::class);
            $fallbackCurrentPeriod = $eligibilityService->defaultPeriod() ?? $eligibilityService->resolveWritePeriod();
            $promotedBy = auth()->id();

            $groups = [];
            $entitlementCodes = [];
            $nullEntitlementIds = [];
            $previousHistoryRows = [];
            $promotedHistoryRows = [];
            $promotedForEligibility = [];
            $count = 0;

            foreach ($students as $student) {
                if ($student->status === 'non_active') {
                    continue;
                }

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

                $oldLevel = (string) ($student->student_level ?: 'Y1S1');
                $oldStudyProgramId = $student->study_program_id;
                $oldGenerationId = $student->generation_id;
                $oldEntitlementCode = $student->entitlement_code ?: Student::generateEntitlementCode($student);
                $oldPeriod = $this->resolveStudentLevelPeriod($student, $oldLevel, $fallbackCurrentPeriod);

                $previousHistoryRows[] = [
                    'student_id' => $student->id,
                    'student_level' => $oldLevel,
                    'period' => $oldPeriod,
                    'study_program_id' => $oldStudyProgramId,
                    'generation_id' => $oldGenerationId,
                    'entitlement_code' => $oldEntitlementCode,
                    'promoted_from_level' => null,
                    'promoted_at' => $student->created_at ?? now(),
                    'promoted_by' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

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

                $computedCode = $shouldRefresh
                    ? Student::generateEntitlementCode($student)
                    : $oldEntitlementCode;

                if ($shouldRefresh) {
                    if ($computedCode === null) {
                        $nullEntitlementIds[] = $student->id;
                    } else {
                        $entitlementCodes[$computedCode][] = $student->id;
                    }
                }

                $targetPeriod = filled($newPeriod)
                    ? trim((string) $newPeriod)
                    : $eligibilityService->resolveNextPeriod($oldPeriod);

                $promotedHistoryRows[] = [
                    'student_id' => $student->id,
                    'student_level' => $next['student_level'],
                    'period' => $targetPeriod,
                    'study_program_id' => $student->study_program_id,
                    'generation_id' => $student->generation_id,
                    'entitlement_code' => $computedCode,
                    'promoted_from_level' => $oldLevel,
                    'promoted_at' => now(),
                    'promoted_by' => $promotedBy,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if ($next['student_level'] !== 'graduated') {
                    $promotedForEligibility[] = [
                        'student_id' => $student->id,
                        'period' => $targetPeriod,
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

            if ($previousHistoryRows !== []) {
                StudentSemesterHistory::insertOrIgnore($previousHistoryRows);
            }

            if ($promotedHistoryRows !== []) {
                StudentSemesterHistory::upsert(
                    $promotedHistoryRows,
                    ['student_id', 'student_level', 'period'],
                    ['study_program_id', 'generation_id', 'entitlement_code', 'promoted_from_level', 'promoted_at', 'promoted_by', 'updated_at']
                );
            }

            // Setiap promote otomatis set status Unpaid / Not Eligible pada periode target
            // tanpa menimpa riwayat Paid dari periode lama.
            if ($promotedForEligibility !== []) {
                $eligibilityRows = [];

                foreach ($promotedForEligibility as $entry) {
                    $eligibilityRows[] = [
                        'student_id' => $entry['student_id'],
                        'period' => $entry['period'],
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

    /**
     * Set or update eligibility status for a student on the target SY period & level.
     */
    public function setEligibilityStatus(
        Student $student,
        bool $isEligible,
        ?string $period = null,
        ?string $studentLevel = null
    ): EligibilityRecord {
        $targetPeriod = app(EligibilityService::class)->resolveWritePeriod($period);
        $targetLevel = filled($studentLevel) ? trim((string) $studentLevel) : ($student->student_level ?: 'Y1S1');

        $existing = EligibilityRecord::where('student_id', $student->id)
            ->where('period', $targetPeriod)
            ->where(function ($q) use ($targetLevel) {
                $q->where('student_level', $targetLevel)
                    ->orWhereNull('student_level');
            })
            ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$targetLevel])
            ->first();

        if ($existing) {
            $existing->update([
                'student_level' => $existing->student_level ?: $targetLevel,
                'is_eligible' => $isEligible,
                'payment_status' => $isEligible ? 'Paid' : 'Unpaid',
            ]);

            return $existing;
        }

        return EligibilityRecord::create([
            'student_id' => $student->id,
            'period' => $targetPeriod,
            'student_level' => $targetLevel,
            'is_eligible' => $isEligible,
            'payment_status' => $isEligible ? 'Paid' : 'Unpaid',
        ]);
    }

    /**
     * Ensure the student's initial semester is recorded in semester history.
     */
    public function recordInitialSemesterHistory(Student $student, ?string $period = null): void
    {
        $student->loadMissing('studyProgram.faculty');
        $resolvedPeriod = app(EligibilityService::class)->resolveWritePeriod($period);
        $level = (string) ($student->student_level ?: 'Y1S1');
        $code = $student->entitlement_code ?: Student::generateEntitlementCode($student);

        StudentSemesterHistory::firstOrCreate(
            [
                'student_id' => $student->id,
                'student_level' => $level,
                'period' => $resolvedPeriod,
            ],
            [
                'study_program_id' => $student->study_program_id,
                'generation_id' => $student->generation_id,
                'entitlement_code' => $code,
                'promoted_from_level' => null,
                'promoted_at' => $student->created_at ?? now(),
            ]
        );
    }

    /**
     * Build chronological per-semester history (entitled, taken, remaining items) for a student.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getSemesterHistory(Student $student): Collection
    {
        $student->loadMissing([
            'studyProgram.faculty',
            'generation',
            'semesterHistories.studyProgram.faculty',
            'eligibilities',
            'distributionTransactions' => fn ($q) => $q
                ->whereIn('status', ['completed', 'partial'])
                ->with(['items.item.category', 'schedule'])
                ->orderBy('pickup_time')
                ->orderBy('id'),
        ]);

        $entries = $this->collectSemesterEntries($student);
        if ($entries->isEmpty()) {
            return collect();
        }

        $preloadedEntitlements = app(EntitlementService::class)
            ->preloadActiveEntitlements(['items.item.category']);

        $assignedTx = $this->assignTransactionsToSemesters($entries, $student->distributionTransactions);

        return $entries->map(function (array $entry, int $index) use ($student, $preloadedEntitlements, $assignedTx): array {
            $transactions = $assignedTx[$index] ?? collect();
            $eligibility = $this->resolveEligibilityForEntry($student, $entry['period'], $entry['student_level']);

            $entitlement = $entry['student_level'] === 'graduated'
                ? null
                : $this->resolveEntitlementForEntry($student, $entry, $preloadedEntitlements);

            $items = $this->buildSemesterItems($student, $entitlement, $transactions, $eligibility['is_eligible']);

            return [
                'student_level' => $entry['student_level'],
                'period' => $entry['period'],
                'entitlement_code' => $entitlement?->code ?? $entry['entitlement_code'],
                'study_program_name' => $entry['study_program']?->name ?? $student->studyProgram?->name,
                'promoted_from_level' => $entry['promoted_from_level'],
                'promoted_at' => $entry['promoted_at'],
                'is_current' => $entry['student_level'] === $student->student_level,
                'eligibility_known' => $eligibility['known'],
                'is_eligible' => $eligibility['is_eligible'],
                'payment_status' => $eligibility['payment_status'],
                'items' => $items,
                'total_entitled' => $items->sum('entitled_qty'),
                'total_taken' => $items->sum('taken_qty'),
                'total_remaining' => $items->sum('remaining_qty'),
            ];
        })->values();
    }

    private function resolveStudentLevelPeriod(Student $student, string $level, string $fallbackPeriod): string
    {
        $history = $student->semesterHistories
            ->where('student_level', $level)
            ->sortByDesc('id')
            ->first();

        if ($history && filled($history->period)) {
            return $history->period;
        }

        $matchingElig = $student->eligibilities
            ->where('student_level', $level)
            ->where('period', '!=', 'default')
            ->sortByDesc('id')
            ->first();

        if ($matchingElig && filled($matchingElig->period)) {
            return $matchingElig->period;
        }

        $latestElig = $student->eligibilities
            ->where('period', '!=', 'default')
            ->sortByDesc('id')
            ->first();

        return ($latestElig && filled($latestElig->period)) ? $latestElig->period : $fallbackPeriod;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function collectSemesterEntries(Student $student): Collection
    {
        $entries = collect();
        $seen = [];

        $addEntry = function (array $candidate) use (&$entries, &$seen): void {
            $level = (string) ($candidate['student_level'] ?? '');
            $period = trim((string) ($candidate['period'] ?? ''));
            if ($level === '') {
                return;
            }

            $key = $level.'|'.$period;
            if (isset($seen[$key])) {
                return;
            }

            // Avoid duplicating a blank-period fallback if the same level already has a named period
            if ($period === '' && $entries->contains(fn (array $row): bool => $row['student_level'] === $level)) {
                return;
            }

            $seen[$key] = true;
            $entries->push($candidate + ['period' => $period]);
        };

        foreach ($student->semesterHistories as $history) {
            $addEntry([
                'student_level' => $history->student_level,
                'period' => $history->period,
                'study_program_id' => $history->study_program_id ?? $student->study_program_id,
                'study_program' => $history->studyProgram ?? $student->studyProgram,
                'generation_id' => $history->generation_id ?? $student->generation_id,
                'entitlement_code' => $history->entitlement_code,
                'promoted_from_level' => $history->promoted_from_level,
                'promoted_at' => $history->promoted_at,
            ]);
        }

        foreach ($student->eligibilities->sortBy('id') as $elig) {
            $level = $elig->student_level ?: $student->student_level;
            if ($elig->period === 'default' && $entries->contains(fn (array $row): bool => $row['student_level'] === $level)) {
                continue;
            }

            $addEntry([
                'student_level' => $level,
                'period' => $elig->period,
                'study_program_id' => $student->study_program_id,
                'study_program' => $student->studyProgram,
                'generation_id' => $student->generation_id,
                'entitlement_code' => null,
                'promoted_from_level' => null,
                'promoted_at' => $elig->created_at,
            ]);
        }

        foreach ($student->distributionTransactions as $tx) {
            $level = $tx->student_level_at_distribution ?: $student->student_level;
            $period = $tx->entitlement_period ?: '';
            $addEntry([
                'student_level' => $level,
                'period' => $period,
                'study_program_id' => $student->study_program_id,
                'study_program' => $student->studyProgram,
                'generation_id' => $student->generation_id,
                'entitlement_code' => null,
                'promoted_from_level' => null,
                'promoted_at' => $tx->pickup_time ?? $tx->created_at,
            ]);
        }

        $currentLevel = (string) ($student->student_level ?? '');
        if ($currentLevel !== '' && ! $entries->contains(fn (array $row): bool => $row['student_level'] === $currentLevel)) {
            $defaultPeriod = app(EligibilityService::class)->defaultPeriod() ?? '';
            $addEntry([
                'student_level' => $currentLevel,
                'period' => $defaultPeriod,
                'study_program_id' => $student->study_program_id,
                'study_program' => $student->studyProgram,
                'generation_id' => $student->generation_id,
                'entitlement_code' => $student->entitlement_code,
                'promoted_from_level' => null,
                'promoted_at' => $student->created_at,
            ]);
        }

        $order = [
            'Y1S1' => 1, 'Y1S2' => 2, 'Y2S1' => 3, 'Y2S2' => 4,
            'Y3S1' => 5, 'Y3S2' => 6, 'Y4S1' => 7, 'Y4S2' => 8,
            'graduated' => 99,
        ];

        return $entries->sortBy(function (array $row) use ($order): string {
            $rank = str_pad((string) ($order[$row['student_level']] ?? 50), 2, '0', STR_PAD_LEFT);

            return $rank.'|'.$row['period'];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @param  Collection<int, DistributionTransaction>  $transactions
     * @return array<int, Collection<int, DistributionTransaction>>
     */
    private function assignTransactionsToSemesters(Collection $entries, Collection $transactions): array
    {
        $buckets = [];

        foreach ($transactions as $tx) {
            $txPeriod = trim((string) ($tx->entitlement_period ?? ''));
            $txLevel = trim((string) ($tx->student_level_at_distribution ?? ''));

            $matchedIndex = null;

            if ($txPeriod !== '' && $txLevel !== '') {
                $matchedIndex = $entries->search(
                    fn (array $e): bool => $e['period'] === $txPeriod && $e['student_level'] === $txLevel
                );
            }

            if ($matchedIndex === false || $matchedIndex === null) {
                if ($txPeriod !== '') {
                    $matchedIndex = $entries->search(fn (array $e): bool => $e['period'] === $txPeriod);
                }
            }

            if ($matchedIndex === false || $matchedIndex === null) {
                if ($txLevel !== '') {
                    $matchedIndex = $entries->search(fn (array $e): bool => $e['student_level'] === $txLevel);
                }
            }

            if ($matchedIndex === false || $matchedIndex === null) {
                $matchedIndex = $entries->keys()->last();
            }

            if ($matchedIndex !== null && $matchedIndex !== false) {
                $buckets[$matchedIndex] ??= collect();
                $buckets[$matchedIndex]->push($tx);
            }
        }

        return $buckets;
    }

    /**
     * @return array{known: bool, is_eligible: bool, payment_status: string}
     */
    private function resolveEligibilityForEntry(Student $student, string $period, string $level): array
    {
        $record = null;

        if ($period !== '' && $level !== '') {
            $record = $student->eligibilities->first(
                fn (EligibilityRecord $elig): bool => $elig->period === $period && $elig->student_level === $level
            ) ?? $student->eligibilities->first(
                fn (EligibilityRecord $elig): bool => $elig->period === $period && $elig->student_level === null
            );
        } elseif ($period !== '') {
            $record = $student->eligibilities->firstWhere('period', $period);
        }

        if (! $record && $level !== '') {
            $record = $student->eligibilities
                ->where('student_level', $level)
                ->where('period', '!=', 'default')
                ->sortByDesc('id')
                ->first();
        }

        if (! $record) {
            return [
                'known' => false,
                'is_eligible' => false,
                'payment_status' => 'Belum Tercatat',
            ];
        }

        return [
            'known' => true,
            'is_eligible' => (bool) $record->is_eligible,
            'payment_status' => $record->payment_status ?: ($record->is_eligible ? 'Paid' : 'Unpaid'),
        ];
    }

    private function resolveEntitlementForEntry(
        Student $student,
        array $entry,
        Collection $preloadedEntitlements
    ): ?Entitlement {
        $probe = $student;

        if ($entry['study_program_id'] !== $student->study_program_id
            || $entry['generation_id'] !== $student->generation_id
            || $entry['student_level'] !== $student->student_level
        ) {
            $probe = $student->replicate(['entitlement_code']);
            $probe->study_program_id = $entry['study_program_id'];
            $probe->generation_id = $entry['generation_id'];
            $probe->student_level = $entry['student_level'];
            $probe->setRelation('studyProgram', $entry['study_program'] ?? $student->studyProgram);
            $probe->entitlement_code = $entry['entitlement_code'] ?? Student::generateEntitlementCode($probe);
        }

        return app(EntitlementService::class)
            ->resolveFromPreloaded($preloadedEntitlements, $probe, $entry['student_level']);
    }

    /**
     * @param  Collection<int, DistributionTransaction>  $transactions
     * @return Collection<int, array<string, mixed>>
     */
    private function buildSemesterItems(
        Student $student,
        ?Entitlement $entitlement,
        Collection $transactions,
        bool $isEligible
    ): Collection {
        $takenByBaseCode = [];

        foreach ($transactions as $tx) {
            foreach ($tx->items as $distItem) {
                $item = $distItem->item;
                if (! $item) {
                    continue;
                }

                $baseCode = $item->base_code ?? $item->code;
                $takenByBaseCode[$baseCode] ??= [
                    'item' => $item,
                    'qty' => 0,
                    'details' => [],
                ];

                $takenByBaseCode[$baseCode]['qty'] += (int) $distItem->quantity;
                $takenByBaseCode[$baseCode]['details'][] = [
                    'quantity' => (int) $distItem->quantity,
                    'size' => $distItem->actual_size ?? $distItem->expected_size ?? '-',
                    'date' => $tx->pickup_time?->format('d/m/Y H:i') ?? $tx->created_at?->format('d/m/Y H:i') ?? '-',
                    'schedule' => $tx->schedule?->name ?? 'Klaim Tertunda / Langsung',
                ];
            }
        }

        $rows = collect();
        $handledCodes = [];

        if ($entitlement) {
            foreach ($entitlement->items as $ei) {
                $item = $ei->item;
                if (! $item) {
                    continue;
                }

                if ($student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                    continue;
                }

                $baseCode = $item->base_code ?? $item->code;
                $handledCodes[$baseCode] = true;

                $entitledQty = (int) $ei->quantity;
                $takenData = $takenByBaseCode[$baseCode] ?? null;
                $takenQty = (int) ($takenData['qty'] ?? 0);
                $remainingQty = max(0, $entitledQty - $takenQty);

                if ($takenQty >= $entitledQty) {
                    $status = 'Complete';
                    $badgeType = 'success';
                } elseif ($takenQty > 0) {
                    $status = 'Partial';
                    $badgeType = 'warning';
                } elseif (! $isEligible) {
                    $status = 'Belum Bayar';
                    $badgeType = 'danger';
                } else {
                    $status = 'Belum Diambil';
                    $badgeType = 'neutral';
                }

                $rows->push([
                    'item' => $item,
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'base_code' => $baseCode,
                    'entitled_qty' => $entitledQty,
                    'taken_qty' => $takenQty,
                    'remaining_qty' => $remainingQty,
                    'details' => $takenData['details'] ?? [],
                    'status' => $status,
                    'badge_type' => $badgeType,
                    'is_extra' => false,
                ]);
            }
        }

        foreach ($takenByBaseCode as $baseCode => $takenData) {
            if (isset($handledCodes[$baseCode])) {
                continue;
            }

            $item = $takenData['item'];
            $rows->push([
                'item' => $item,
                'item_id' => $item->id,
                'item_name' => $item->name,
                'base_code' => $baseCode,
                'entitled_qty' => 0,
                'taken_qty' => (int) $takenData['qty'],
                'remaining_qty' => 0,
                'details' => $takenData['details'],
                'status' => 'Complete',
                'badge_type' => 'success',
                'is_extra' => true,
            ]);
        }

        return $rows->values();
    }
}
