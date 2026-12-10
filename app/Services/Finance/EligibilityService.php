<?php

namespace App\Services\Finance;

use App\Models\DistributionSchedule;
use App\Models\EligibilityRecord;
use App\Models\Student;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EligibilityService
{
    public function search(?string $search, ?string $period = null): LengthAwarePaginator
    {
        $search = str_replace(['%', '_'], ['\%', '\_'], $search ?? '');

        return Student::with([
            'studyProgram.faculty',
            'generation',
            'eligibilityRecords',
            'eligibilities' => function ($q) use ($period) {
                if (filled($period)) {
                    $q->where('period', $period);
                }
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

    public function toggle(Student $student, ?string $period = null): string
    {
        $targetPeriod = $this->resolveWritePeriod($period);

        return DB::transaction(function () use ($student, $targetPeriod) {
            $record = EligibilityRecord::where('student_id', $student->id)
                ->where('period', $targetPeriod)
                ->lockForUpdate()
                ->first();

            if ($record && $record->is_eligible) {
                $record->update([
                    'student_level' => $record->student_level ?: $student->student_level,
                    'is_eligible' => false,
                    'payment_status' => 'Unpaid',
                ]);

                return "Status kelayakan mahasiswa {$student->name} ({$targetPeriod}) berhasil diubah menjadi Belum Lunas.";
            }

            if ($record) {
                $record->update([
                    'student_level' => $record->student_level ?: $student->student_level,
                    'is_eligible' => true,
                    'payment_status' => 'Paid',
                ]);
            } else {
                EligibilityRecord::create([
                    'student_id' => $student->id,
                    'period' => $targetPeriod,
                    'student_level' => $student->student_level,
                    'is_eligible' => true,
                    'payment_status' => 'Paid',
                ]);
            }

            return "Mahasiswa {$student->name} ({$targetPeriod}) berhasil di-set Layak (Lunas).";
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

        $computed = $this->computedCurrentPeriod();

        return $computed !== $base ? $computed : $base.' (Berikutnya)';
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

        $merged = array_values(array_unique(array_filter(
            array_map(fn ($value) => trim((string) $value), array_merge($fromEligibility, $fromSchedules)),
            fn (string $value) => $value !== ''
        )));
        rsort($merged);

        return $merged;
    }
}
