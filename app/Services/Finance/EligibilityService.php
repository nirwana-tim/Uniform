<?php

namespace App\Services\Finance;

use App\Models\DistributionSchedule;
use App\Models\EligibilityRecord;
use App\Models\Student;
use App\Models\StudentSemesterHistory;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EligibilityService
{
    public function search(?string $search, ?string $period = null, ?string $studentLevel = null): LengthAwarePaginator
    {
        $search = str_replace(['%', '_'], ['\%', '\_'], $search ?? '');

        return Student::with([
            'studyProgram.faculty',
            'generation',
            'eligibilityRecords',
            'semesterHistories:id,student_id,student_level,period',
            'eligibilities' => function ($q) use ($period, $studentLevel) {
                if (filled($period)) {
                    $q->where('period', $period);
                }

                if (filled($studentLevel)) {
                    $q->where(fn ($sq) => $sq->where('student_level', $studentLevel)->orWhereNull('student_level'))
                        ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$studentLevel]);
                }

                $q->orderByDesc('id');
            },
        ])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('nim', 'like', "%{$search}%")
                        ->orWhere('email_kampus', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();
    }

    public function toggle(Student $student, ?string $period = null, ?string $studentLevel = null): string
    {
        $targetPeriod = $this->resolveWritePeriod($period);
        $explicitLevel = filled($studentLevel) ? trim((string) $studentLevel) : null;

        return DB::transaction(function () use ($student, $targetPeriod, $explicitLevel) {
            $student->loadMissing('studyProgram.faculty');

            $historicalLevel = $explicitLevel ?? StudentSemesterHistory::query()
                ->where('student_id', $student->id)
                ->where('period', $targetPeriod)
                ->orderByDesc('id')
                ->value('student_level');

            $resolvedLevel = $historicalLevel ?: ($student->student_level ?: 'Y1S1');

            $recordQuery = EligibilityRecord::where('student_id', $student->id)
                ->where('period', $targetPeriod);

            if ($explicitLevel !== null) {
                $recordQuery->where(fn ($q) => $q->where('student_level', $explicitLevel)->orWhereNull('student_level'))
                    ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$explicitLevel]);
            } else {
                $recordQuery->orderByDesc('id');
            }

            $record = $recordQuery->lockForUpdate()->first();

            if ($record && $record->is_eligible) {
                $record->update([
                    'student_level' => $record->student_level ?: $resolvedLevel,
                    'is_eligible' => false,
                    'payment_status' => 'Unpaid',
                ]);

                return "Status kelayakan mahasiswa {$student->name} ({$targetPeriod} · {$resolvedLevel}) berhasil diubah menjadi Belum Lunas.";
            }

            if ($record) {
                $record->update([
                    'student_level' => $record->student_level ?: $resolvedLevel,
                    'is_eligible' => true,
                    'payment_status' => 'Paid',
                ]);
            } else {
                EligibilityRecord::create([
                    'student_id' => $student->id,
                    'period' => $targetPeriod,
                    'student_level' => $resolvedLevel,
                    'is_eligible' => true,
                    'payment_status' => 'Paid',
                ]);
            }

            $facultyCode = $student->studyProgram?->faculty?->code;
            $prodiCode = $student->studyProgram?->code;
            $historicalCode = ($facultyCode && $prodiCode)
                ? $resolvedLevel.$facultyCode.$prodiCode
                : $student->entitlement_code;

            StudentSemesterHistory::firstOrCreate(
                [
                    'student_id' => $student->id,
                    'student_level' => $resolvedLevel,
                    'period' => $targetPeriod,
                ],
                [
                    'study_program_id' => $student->study_program_id,
                    'generation_id' => $student->generation_id,
                    'entitlement_code' => $historicalCode,
                    'promoted_from_level' => null,
                    'promoted_at' => now(),
                ]
            );

            return "Mahasiswa {$student->name} ({$targetPeriod} · {$resolvedLevel}) berhasil di-set Layak (Lunas).";
        });
    }

    /**
     * Periode SY aktif default dari database (null jika belum ada di database).
     */
    public function defaultPeriod(): ?string
    {
        return $this->availablePeriods()[0] ?? null;
    }

    /**
     * Resolve periode SY untuk operasi tulis yang membutuhkan kolom non-null saat database masih kosong.
     */
    public function resolveWritePeriod(?string $period = null): string
    {
        if (filled($period)) {
            return trim((string) $period);
        }

        return $this->defaultPeriod() ?? $this->computedCurrentPeriod();
    }

    /**
     * Hitung periode SY berikutnya dari periode acuan (mis. 2025/2026 Ganjil -> 2025/2026 Genap).
     */
    public function resolveNextPeriod(?string $currentPeriod = null): string
    {
        $base = filled($currentPeriod)
            ? trim((string) $currentPeriod)
            : ($this->defaultPeriod() ?? $this->computedCurrentPeriod());

        if (preg_match('/^(\d{4})\/(\d{4})\s+(Ganjil|Genap)$/i', $base, $matches)) {
            $startYear = (int) $matches[1];
            $endYear = (int) $matches[2];
            $term = strtolower($matches[3]);

            if ($term === 'ganjil') {
                return "{$startYear}/{$endYear} Genap";
            }

            return ($startYear + 1).'/'.($endYear + 1).' Ganjil';
        }

        if (preg_match('/^(\d{4})\/(\d{4})$/', $base, $matches)) {
            return "{$matches[1]}/{$matches[2]} Genap";
        }

        if (preg_match('/^(.*)\s+\(Tahap\s+(\d+)\)$/u', $base, $matches)) {
            $nextStage = ((int) $matches[2]) + 1;

            return trim($matches[1])." (Tahap {$nextStage})";
        }

        return $base.' (Tahap 2)';
    }

    private function computedCurrentPeriod(): string
    {
        $year = (int) now()->format('Y');
        $month = (int) now()->format('n');

        return $month >= 7
            ? "{$year}/".($year + 1).' Ganjil'
            : ($year - 1)."/{$year} Genap";
    }

    /**
     * Ambil seluruh Periode SY yang tersimpan di database (tanpa nilai hardcode).
     *
     * @return list<string>
     */
    public function availablePeriods(): array
    {
        $fromEligibility = EligibilityRecord::query()
            ->whereNotNull('period')
            ->where('period', '!=', '')
            ->where('period', '!=', 'default')
            ->distinct()
            ->pluck('period')
            ->all();

        $fromSchedules = DistributionSchedule::query()
            ->whereNotNull('period')
            ->where('period', '!=', '')
            ->distinct()
            ->pluck('period')
            ->all();

        $fromHistories = StudentSemesterHistory::query()
            ->whereNotNull('period')
            ->where('period', '!=', '')
            ->where('period', '!=', 'default')
            ->distinct()
            ->pluck('period')
            ->all();

        $merged = array_values(array_unique(array_filter(
            array_map(fn ($value) => trim((string) $value), array_merge($fromEligibility, $fromSchedules, $fromHistories)),
            fn (string $value) => $value !== ''
        )));
        rsort($merged);

        return $merged;
    }
}
