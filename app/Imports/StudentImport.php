<?php

namespace App\Imports;

use App\Models\EligibilityRecord;
use App\Models\Faculty;
use App\Models\Item;
use App\Models\ItemSize;
use App\Models\Student;
use App\Models\StudentGeneration;
use App\Models\StudentSemesterHistory;
use App\Models\StudentSizeItem;
use App\Models\StudentSizeProfile;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\CacheKeyRegistry;
use App\Services\Finance\EligibilityService;
use App\Services\Master\GenerationResolverService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Validators\Failure;
use Maatwebsite\Excel\Validators\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class StudentImport extends StringValueBinder implements ToCollection, WithCustomValueBinder, WithMultipleSheets
{
    private int $totalRows = 0;

    private int $importedCount = 0;

    /** @var Collection<int, StudyProgram>|null */
    private ?Collection $studyPrograms = null;

    /** @var Collection<string, StudentGeneration> */
    private Collection $generations;

    /** @var Collection<string, int> */
    private Collection $studentIds;

    public function collection(Collection $rows): void
    {
        $this->processRows($rows);
    }

    public function processRows(Collection $rows): void
    {
        $records = $this->recordsFromRows($rows);
        $this->totalRows = count($records);
        $this->studyPrograms = StudyProgram::query()->with('faculty')->get();
        $this->generations = StudentGeneration::query()->get()->keyBy('code');

        $failures = $this->validateRecords($records);

        if ($failures !== []) {
            throw new ValidationException(
                IlluminateValidationException::withMessages([]),
                $failures
            );
        }

        $items = Item::with('category')->get(['id', 'name', 'code', 'category_id']);

        $shirtItems = $items->filter(fn ($i) => $i->category?->code === 'UNF'
            || str_contains(strtolower($i->name), 'uniform')
            || str_contains(strtolower($i->name), 'seragam')
            || str_contains(strtolower($i->code), 'unf'))->values();

        $shoeItems = $items->filter(fn ($i) => $i->category?->code === 'SHO'
            || str_contains(strtolower($i->name), 'sepatu')
            || str_contains(strtolower($i->name), 'shoe')
            || str_contains(strtolower($i->code), 'sho'))->values();

        DB::transaction(function () use ($records, $shirtItems, $shoeItems) {
            $this->persistStudents($records);
            $this->persistSizes($records, $shirtItems, $shoeItems);
            $this->importedCount = count($records);
        });

        CacheKeyRegistry::forgetStudentCounts();
        CacheKeyRegistry::forgetAcademicStructure();
    }

    /**
     * Upsert every student row in one statement, then read the ids back once.
     *
     * @param  array<int, array<string, mixed>>  $records
     */
    private function persistStudents(array $records): void
    {
        if ($records === []) {
            $this->studentIds = collect();

            return;
        }

        $now = now();
        $rows = [];
        $nims = array_values(array_unique(array_filter(array_column($records, 'nim'))));
        $existingStudents = $nims === []
            ? collect()
            : Student::query()
                ->with(['studyProgram.faculty', 'eligibilities', 'semesterHistories'])
                ->whereIn('nim', $nims)
                ->get()
                ->keyBy('nim');

        foreach ($records as $record) {
            $studyProgram = $this->resolveStudyProgram($record['program']);
            $generation = $this->resolveProgramLevel($record['nim']);

            $rows[] = [
                'nim' => $record['nim'],
                'name' => $record['name'],
                'gender' => $record['gender'],
                'email_kampus' => $record['email_kampus'],
                'email_pribadi' => $record['email_pribadi'],
                'study_program_id' => $studyProgram->id,
                'generation_id' => $generation->id,
                'student_level' => $record['student_level'],
                'current_semester' => $record['student_level'],
                'entitlement_code' => ($record['student_level'] ?? 'Y1S1')
                    .($studyProgram->faculty->code ?? 'FHS')
                    .$studyProgram->code,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Student::upsert(
            $rows,
            ['nim'],
            [
                'name',
                'gender',
                'email_kampus',
                'email_pribadi',
                'study_program_id',
                'generation_id',
                'student_level',
                'current_semester',
                'entitlement_code',
                'updated_at',
            ]
        );

        $this->studentIds = Student::query()
            ->whereIn('nim', array_column($rows, 'nim'))
            ->pluck('id', 'nim');

        $eligibilityService = app(EligibilityService::class);
        $basePeriod = $eligibilityService->resolveWritePeriod();
        $historyRows = [];
        $eligibilityRows = [];

        foreach ($rows as $row) {
            $studentId = $this->studentIds[$row['nim']] ?? null;
            if (! $studentId) {
                continue;
            }

            $existing = $existingStudents->get($row['nim']);
            $oldLevel = $existing?->student_level;
            $levelChanged = $existing && filled($oldLevel) && filled($row['student_level']) && $oldLevel !== $row['student_level'];

            $targetPeriod = $basePeriod;

            if ($levelChanged) {
                $oldPeriod = $existing->semesterHistories
                    ->where('student_level', $oldLevel)
                    ->sortByDesc('id')
                    ->first()?->period
                    ?? $existing->eligibilities
                        ->where('student_level', $oldLevel)
                        ->where('period', '!=', 'default')
                        ->sortByDesc('id')
                        ->first()?->period
                    ?? $existing->eligibilities
                        ->where('period', '!=', 'default')
                        ->sortByDesc('id')
                        ->first()?->period
                    ?? $basePeriod;

                $historyRows[] = [
                    'student_id' => $studentId,
                    'student_level' => $oldLevel,
                    'period' => $oldPeriod,
                    'study_program_id' => $existing->study_program_id,
                    'generation_id' => $existing->generation_id,
                    'entitlement_code' => $existing->entitlement_code ?: Student::generateEntitlementCode($existing),
                    'promoted_from_level' => null,
                    'promoted_at' => $existing->created_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                EligibilityRecord::where('student_id', $studentId)
                    ->where('period', $oldPeriod)
                    ->whereNull('student_level')
                    ->update(['student_level' => $oldLevel]);

                if ($targetPeriod === $oldPeriod) {
                    $targetPeriod = $eligibilityService->resolveNextPeriod($oldPeriod);
                }
            }

            $historyRows[] = [
                'student_id' => $studentId,
                'student_level' => $row['student_level'],
                'period' => $targetPeriod,
                'study_program_id' => $row['study_program_id'],
                'generation_id' => $row['generation_id'],
                'entitlement_code' => $row['entitlement_code'],
                'promoted_from_level' => $levelChanged ? $oldLevel : null,
                'promoted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($row['student_level'] !== 'graduated') {
                $eligibilityRows[] = [
                    'student_id' => $studentId,
                    'period' => $targetPeriod,
                    'student_level' => $row['student_level'],
                    'is_eligible' => false,
                    'payment_status' => 'Unpaid',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($historyRows !== []) {
            StudentSemesterHistory::insertOrIgnore($historyRows);
        }

        if ($eligibilityRows !== []) {
            EligibilityRecord::insertOrIgnore($eligibilityRows);
        }
    }

    /**
     * Upsert size profiles (including generic baju_size / sepatu_size) and
     * sync every UNF/SHO item size row in constant batch queries.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @param  Collection<int, Item>  $shirtItems
     * @param  Collection<int, Item>  $shoeItems
     */
    private function persistSizes(array $records, Collection $shirtItems, Collection $shoeItems): void
    {
        $withSizes = array_values(array_filter(
            $records,
            fn (array $record): bool => ! empty($record['shirt_size']) || ! empty($record['shoe_size'])
        ));

        if ($withSizes === []) {
            return;
        }

        $now = now();
        $studentIds = $this->studentIds->all();
        $existingProfiles = StudentSizeProfile::query()
            ->whereIn('student_id', array_values($studentIds))
            ->get(['id', 'student_id', 'baju_size', 'sepatu_size', 'filled_at'])
            ->keyBy('student_id');

        $sizeLookup = ItemSize::query()
            ->get(['code', 'label', 'is_baju', 'is_sepatu']);

        $bajuCodeMap = [];
        $sepatuCodeMap = [];
        foreach ($sizeLookup as $sz) {
            if ($sz->is_baju) {
                $bajuCodeMap[Str::upper($sz->label)] = $sz->code;
                $bajuCodeMap[Str::upper($sz->code)] = $sz->code;
            }
            if ($sz->is_sepatu) {
                $sepatuCodeMap[Str::upper($sz->label)] = $sz->code;
                $sepatuCodeMap[Str::upper($sz->code)] = $sz->code;
            }
        }

        $profileUpserts = [];
        foreach ($withSizes as $record) {
            $studentId = $studentIds[$record['nim']] ?? null;
            if (! $studentId) {
                continue;
            }

            $existing = $existingProfiles->get($studentId);
            $bajuSize = ! empty($record['shirt_size']) ? trim((string) $record['shirt_size']) : ($existing?->baju_size);
            $sepatuSize = ! empty($record['shoe_size']) ? trim((string) $record['shoe_size']) : ($existing?->sepatu_size);

            $profileUpserts[$studentId] = [
                'student_id' => $studentId,
                'baju_size' => $bajuSize,
                'sepatu_size' => $sepatuSize,
                'is_filled' => true,
                'filled_at' => $existing?->filled_at ?? $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($profileUpserts !== []) {
            StudentSizeProfile::upsert(
                array_values($profileUpserts),
                ['student_id'],
                ['baju_size', 'sepatu_size', 'is_filled', 'filled_at', 'updated_at']
            );
        }

        $profiles = StudentSizeProfile::query()
            ->whereIn('student_id', array_values($studentIds))
            ->pluck('id', 'student_id');

        $sizeRows = [];
        $seen = [];

        foreach ($withSizes as $record) {
            $studentId = $studentIds[$record['nim']] ?? null;
            $profileId = $studentId ? $profiles[$studentId] ?? null : null;

            if (! $profileId) {
                continue;
            }

            if (! empty($record['shirt_size']) && $shirtItems->isNotEmpty()) {
                $rawBaju = trim((string) $record['shirt_size']);
                $normalizedBaju = $bajuCodeMap[Str::upper($rawBaju)] ?? $rawBaju;

                foreach ($shirtItems as $shirtItem) {
                    $key = $profileId.'-'.$shirtItem->id;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $sizeRows[] = [
                        'size_profile_id' => $profileId,
                        'item_id' => $shirtItem->id,
                        'size' => $normalizedBaju,
                        'change_count' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (! empty($record['shoe_size']) && $shoeItems->isNotEmpty()) {
                $rawSepatu = trim((string) $record['shoe_size']);
                $normalizedSepatu = $sepatuCodeMap[Str::upper($rawSepatu)] ?? $rawSepatu;

                foreach ($shoeItems as $shoeItem) {
                    $key = $profileId.'-'.$shoeItem->id;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $sizeRows[] = [
                        'size_profile_id' => $profileId,
                        'item_id' => $shoeItem->id,
                        'size' => $normalizedSepatu,
                        'change_count' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if ($sizeRows !== []) {
            StudentSizeItem::upsert(
                $sizeRows,
                ['size_profile_id', 'item_id'],
                ['size', 'updated_at']
            );
        }
    }

    public function sheets(): array
    {
        return [
            0 => new class($this) extends StringValueBinder implements ToCollection, WithCustomValueBinder
            {
                public function __construct(private StudentImport $parent) {}

                public function collection(Collection $rows): void
                {
                    $this->parent->processRows($rows);
                }
            },
        ];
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
            $values = array_values($row instanceof Collection ? $row->toArray() : (array) $row);

            if ($this->shouldSkipRow($values)) {
                continue;
            }

            $nim = $this->clean($values[0] ?? null);
            if (! $nim) {
                continue;
            }

            $emailKampus = $this->clean($values[6] ?? null);

            $records[] = [
                'row' => $index + 1,
                'nim' => $nim,
                'name' => $this->clean($values[1] ?? null),
                'program' => $this->clean($values[2] ?? null),
                'gender' => $this->normalizeGender($this->clean($values[3] ?? null)),
                'shirt_size' => $this->clean($values[4] ?? null),
                'shoe_size' => $this->clean($values[5] ?? null),
                'email_kampus' => $emailKampus,
                'email_pribadi' => $this->clean($values[7] ?? null),
                'student_type_raw' => $this->clean($values[8] ?? null),
            ];
        }

        return $records;
    }

    private function validateRecords(array &$records): array
    {
        $failures = [];
        $seenNims = [];
        $seenEmails = [];
        $emailOwners = $this->buildEmailOwners($records);

        foreach ($records as &$record) {
            $validator = Validator::make($record, [
                'nim' => ['required', 'string', 'max:20'],
                'name' => ['required', 'string', 'max:255'],
                'gender' => ['required', 'in:L,P'],
                'program' => ['required', 'string'],
                'email_kampus' => ['nullable', 'email', 'max:255'],
                'email_pribadi' => ['nullable', 'email', 'max:255'],
            ], [
                'gender.required' => 'Gender wajib diisi (L/P atau Laki-laki/Perempuan).',
                'gender.in' => 'Gender harus Laki-laki (L) atau Perempuan (P).',
            ]);

            foreach ($validator->errors()->messages() as $attribute => $messages) {
                $failures[] = new Failure($record['row'], $attribute, $messages, $record);
            }

            if (isset($seenNims[$record['nim']])) {
                $failures[] = new Failure($record['row'], 'nim', ['NIM duplikat pada file ini.'], $record);
            }
            $seenNims[$record['nim']] = true;

            foreach (['email_kampus', 'email_pribadi'] as $field) {
                $email = $record[$field] ?? null;

                if (! $email) {
                    continue;
                }

                $key = Str::lower($email);

                if (isset($seenEmails[$key])) {
                    $failures[] = new Failure($record['row'], $field, ['Email duplikat pada file ini.'], $record);

                    continue;
                }

                $seenEmails[$key] = true;

                $owner = $emailOwners[$key] ?? null;

                if ($owner !== null && $owner !== $record['nim']) {
                    $failures[] = new Failure($record['row'], $field, ['Email sudah digunakan oleh mahasiswa atau akun lain.'], $record);
                }
            }

            $rawType = $record['student_type_raw'] ?? '';
            $type = strtolower($rawType);

            $record['student_level'] = match (true) {
                str_contains($type, 'graduated') || str_contains($type, 'lulus') || str_contains($type, 'alumni') => 'graduated',
                str_contains($type, 'year 1 sem 1') || str_contains($type, 'y1s1') || str_contains($type, 'freshman') => 'Y1S1',
                str_contains($type, 'year 1 sem 2') || str_contains($type, 'y1s2') => 'Y1S2',
                str_contains($type, 'year 2 sem 1') || str_contains($type, 'year 2 sem 3') || str_contains($type, 'y2s1') || str_contains($type, 'y2s3') => 'Y2S1',
                str_contains($type, 'year 2 sem 2') || str_contains($type, 'year 2 sem 4') || str_contains($type, 'y2s2') || str_contains($type, 'y2s4') => 'Y2S2',
                str_contains($type, 'year 3 sem 1') || str_contains($type, 'y3s1') => 'Y3S1',
                str_contains($type, 'year 3 sem 2') || str_contains($type, 'y3s2') => 'Y3S2',
                str_contains($type, 'year 4 sem 1') || str_contains($type, 'y4s1') => 'Y4S1',
                str_contains($type, 'year 4 sem 2') || str_contains($type, 'y4s2') => 'Y4S2',
                str_contains($type, 'continuing') => 'Y2S1',
                default => 'Y1S1',
            };

            if ($rawType && $record['student_level'] === 'Y1S1' && ! str_contains($type, 'year 1 sem 1')
                && ! str_contains($type, 'y1s1') && ! str_contains($type, 'freshman')) {
                $failures[] = new Failure($record['row'], 'student_type_raw', ["Tipe mahasiswa '{$rawType}' tidak dikenali, default ke {$record['student_level']}."], $record);
            }
        }

        return $failures;
    }

    private function shouldSkipRow(array $values): bool
    {
        $firstCell = $this->clean($values[0] ?? null);

        if ($firstCell === null) {
            return collect($values)->filter(fn ($value): bool => $this->clean($value) !== null)->isEmpty();
        }

        return Str::startsWith(Str::upper($firstCell), [
            'TEMPLATE IMPORT',
            'ISI DATA',
            'URUTAN KOLOM',
            'NIM',
            'FULL NAME',
            'CONTOH FORMAT',
            'CONTOH',
            'EXAMPLE',
        ]);
    }

    /**
     * Map lower-cased email => owning NIM ("__account__" for non-student accounts).
     *
     * @param  array<int, array<string, mixed>>  $records
     * @return array<string, string>
     */
    private function buildEmailOwners(array $records): array
    {
        $emails = collect($records)
            ->flatMap(fn (array $record): array => [$record['email_kampus'] ?? null, $record['email_pribadi'] ?? null])
            ->filter()
            ->map(fn (string $email): string => Str::lower($email))
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            return [];
        }

        $owners = [];

        $students = Student::withTrashed()
            ->where(function ($query) use ($emails) {
                $query->whereIn(DB::raw('LOWER(email_kampus)'), $emails)
                    ->orWhereIn(DB::raw('LOWER(email_pribadi)'), $emails);
            })
            ->get(['nim', 'user_id', 'email_kampus', 'email_pribadi']);

        foreach ($students as $student) {
            foreach ([$student->email_kampus, $student->email_pribadi] as $email) {
                if ($email) {
                    $owners[Str::lower($email)] ??= $student->nim;
                }
            }
        }

        $users = User::query()
            ->whereIn(DB::raw('LOWER(email)'), $emails)
            ->get(['id', 'email']);

        if ($users->isNotEmpty()) {
            $nimByUser = Student::query()
                ->whereIn('user_id', $users->pluck('id'))
                ->pluck('nim', 'user_id');

            foreach ($users as $user) {
                $owners[Str::lower($user->email)] ??= $nimByUser[$user->id] ?? '__account__';
            }
        }

        return $owners;
    }

    private function resolveStudyProgram(?string $value): StudyProgram
    {
        if (! $value) {
            $value = 'Umum';
        }

        $normalized = $this->normalizeProgramName($value);

        $this->studyPrograms ??= StudyProgram::query()->with('faculty')->get();

        $found = $this->studyPrograms->first(function (StudyProgram $program) use ($value, $normalized): bool {
            $pNorm = $this->normalizeProgramName($program->name);

            return Str::lower($program->code) === Str::lower($value)
                || $pNorm === $normalized
                || str_contains($pNorm, $normalized)
                || str_contains($normalized, $pNorm);
        });

        if ($found) {
            return $found;
        }

        $faculty = Faculty::first() ?? Faculty::create(['code' => 'FHS', 'name' => 'Fakultas Kesehatan & Sains']);
        $code = Str::upper(Str::slug($value, ''));
        $code = strlen($code) > 10 ? substr($code, 0, 10) : ($code ?: 'PRODI');

        $program = StudyProgram::firstOrCreate(
            ['name' => trim($value)],
            [
                'code' => $code,
                'faculty_id' => $faculty->id,
            ]
        );

        $this->studyPrograms->push($program->loadMissing('faculty'));

        return $program;
    }

    private function resolveProgramLevel(?string $nim): StudentGeneration
    {
        $code = $nim ? app(GenerationResolverService::class)->parseCodeFromNim($nim) : null;

        if ($code !== null) {
            if (! isset($this->generations[$code])) {
                $yearPrefix = '20'.substr($code, 0, 2);
                $yearSuffix = '20'.substr($code, 2, 2);

                $this->generations[$code] = StudentGeneration::firstOrCreate(
                    ['code' => $code],
                    ['name' => $yearPrefix.'/'.$yearSuffix]
                );
            }

            return $this->generations[$code];
        }

        if ($this->generations->isEmpty()) {
            $generation = StudentGeneration::first()
                ?? StudentGeneration::create(['code' => '2526', 'name' => '2025/2026']);

            $this->generations[$generation->code] = $generation;
        }

        $generation = $this->generations->first();

        if (! $generation instanceof StudentGeneration) {
            throw new \RuntimeException('Gagal menyiapkan data generasi untuk import mahasiswa.');
        }

        return $generation;
    }

    private function normalizeGender(?string $gender): ?string
    {
        if (! $gender) {
            return null;
        }
        $g = Str::upper(trim($gender));
        if ($g === 'P' || str_contains($g, 'PEREMPUAN') || str_contains($g, 'FEMALE')) {
            return 'P';
        }
        if ($g === 'L' || str_contains($g, 'LAKI') || str_contains($g, 'MALE')) {
            return 'L';
        }

        return null;
    }

    private function normalizeProgramName(string $value): string
    {
        return Str::of($value)
            ->upper()
            ->replaceMatches('/\s+\d+$/', '')
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();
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
