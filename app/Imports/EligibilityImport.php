<?php

namespace App\Imports;

use App\Models\EligibilityRecord;
use App\Models\Student;
use App\Models\StudentLevel;
use App\Models\StudentSemesterHistory;
use App\Services\Finance\EligibilityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Validators\Failure;
use Maatwebsite\Excel\Validators\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class EligibilityImport extends StringValueBinder implements ToCollection, WithCustomValueBinder, WithHeadingRow, WithMultipleSheets
{
    private int $importedCount = 0;

    private int $totalRows = 0;

    public function sheets(): array
    {
        $parent = $this;

        return [
            0 => new class($parent) extends StringValueBinder implements ToCollection, WithCustomValueBinder, WithHeadingRow
            {
                public function __construct(private EligibilityImport $parent) {}

                public function headingRow(): int
                {
                    return $this->parent->headingRow();
                }

                public function collection(Collection $rows): void
                {
                    $this->parent->collection($rows);
                }
            },
        ];
    }

    public function headingRow(): int
    {
        return 4;
    }

    public function collection(Collection $rows): void
    {
        $records = $this->recordsFromRows($rows);
        $this->totalRows = count($records);

        $failures = $this->validateRecords($records);
        if ($failures !== []) {
            throw new ValidationException(
                IlluminateValidationException::withMessages([]),
                $failures
            );
        }

        DB::transaction(function () use ($records) {
            $nims = array_values(array_unique(array_filter(array_column($records, 'nim'))));

            if ($nims === []) {
                return;
            }

            $students = Student::query()
                ->with('studyProgram.faculty')
                ->whereIn('nim', $nims)
                ->get(['id', 'nim', 'student_level', 'study_program_id', 'generation_id', 'entitlement_code'])
                ->keyBy('nim');

            $defaultPeriod = app(EligibilityService::class)->resolveWritePeriod();
            $now = now();
            $rows = [];
            $historyRows = [];

            foreach ($records as $record) {
                $student = $students->get($record['nim']);
                if (! $student) {
                    continue;
                }

                $statusBayar = strtolower(trim((string) $record['status_bayar']));
                $isEligible = in_array($statusBayar, ['lunas', 'paid', 'bayar', 'ya', '1', 'true', 'yes', 'sudah'], true);
                $period = filled($record['periode_sy']) ? $record['periode_sy'] : $defaultPeriod;
                $level = $record['level'] ?: ($student->student_level ?: 'Y1S1');
                $facultyCode = $student->studyProgram?->faculty?->code;
                $prodiCode = $student->studyProgram?->code;
                $historicalEntitlementCode = ($facultyCode && $prodiCode)
                    ? $level.$facultyCode.$prodiCode
                    : $student->entitlement_code;

                $dedupeKey = $student->id.'|'.$period.'|'.$level;
                $rows[$dedupeKey] = [
                    'student_id' => $student->id,
                    'period' => $period,
                    'student_level' => $level,
                    'is_eligible' => $isEligible,
                    'payment_status' => $isEligible ? 'Paid' : 'Unpaid',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $historyRows[$dedupeKey] = [
                    'student_id' => $student->id,
                    'student_level' => $level,
                    'period' => $period,
                    'study_program_id' => $student->study_program_id,
                    'generation_id' => $student->generation_id,
                    'entitlement_code' => $historicalEntitlementCode,
                    'promoted_from_level' => null,
                    'promoted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $this->importedCount = count($rows);

            if ($rows !== []) {
                EligibilityRecord::upsert(
                    array_values($rows),
                    ['student_id', 'period', 'student_level'],
                    ['is_eligible', 'payment_status', 'updated_at']
                );
            }

            if ($historyRows !== []) {
                StudentSemesterHistory::insertOrIgnore(array_values($historyRows));
            }
        });
    }

    public function getTotalRows(): int
    {
        return $this->totalRows;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function countRows(Collection $rows): int
    {
        return count($this->recordsFromRows($rows));
    }

    private function recordsFromRows(Collection $rows): array
    {
        $records = [];

        foreach ($rows as $index => $row) {
            $values = $row instanceof Collection ? $row->toArray() : (array) $row;

            $nim = $this->clean($values['nim'] ?? null);
            $statusBayar = $this->clean($values['payment_status'] ?? $values['status_bayar'] ?? null);
            $periodeSy = $this->clean($values['period'] ?? $values['periode_sy'] ?? $values['sy'] ?? $values['tahun_ajaran'] ?? null);
            $level = $this->clean($values['student_level'] ?? $values['level'] ?? null);

            if ($nim === null && $statusBayar === null) {
                continue;
            }

            $records[] = [
                'row' => $index + $this->headingRow() + 1,
                'nim' => $nim,
                'periode_sy' => $periodeSy,
                'level' => $level,
                'status_bayar' => $statusBayar,
            ];
        }

        return $records;
    }

    private function validateRecords(array &$records): array
    {
        $failures = [];
        $nims = array_filter(array_map(fn ($r) => $r['nim'], $records));
        $validNims = $nims !== [] ? Student::whereIn('nim', $nims)->pluck('nim')->flip() : collect();
        $validLevels = StudentLevel::query()->pluck('kode')->flip();

        foreach ($records as &$record) {
            $rules = [
                'nim' => ['required', 'string', 'max:50'],
                'periode_sy' => ['nullable', 'string', 'max:50'],
                'level' => ['nullable', 'string', 'max:20'],
                'status_bayar' => ['required', 'string', 'max:50'],
            ];

            $validator = Validator::make($record, $rules);

            if ($record['nim'] !== null && ! $validNims->has($record['nim'])) {
                $validator->errors()->add('nim', 'NIM tidak ditemukan di database.');
            }

            if ($record['level'] !== null && ! $validLevels->has($record['level'])) {
                $validator->errors()->add('level', "Student Level '{$record['level']}' tidak valid.");
            }

            foreach ($validator->errors()->messages() as $attribute => $messages) {
                $failures[] = new Failure($record['row'], $attribute, $messages, $record);
            }
        }

        return $failures;
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_numeric($value) && (str_contains(strtolower((string) $value), 'e+') || is_float($value))) {
            $value = number_format((float) $value, 0, '', '');
        }
        $value = ltrim(trim((string) $value), "'");

        return $value === '' ? null : $value;
    }
}
