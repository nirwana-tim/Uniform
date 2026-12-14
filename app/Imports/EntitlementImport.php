<?php

namespace App\Imports;

use App\Models\Entitlement;
use App\Models\EntitlementItem;
use App\Models\Item;
use App\Models\Student;
use App\Models\StudentGeneration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithValidation;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class EntitlementImport extends StringValueBinder implements SkipsEmptyRows, ToCollection, WithCustomValueBinder, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedCount = 0;

    private int $totalRows = 0;

    public function sheets(): array
    {
        $parent = $this;

        return [
            0 => new class($parent) extends StringValueBinder implements SkipsEmptyRows, ToCollection, WithCustomValueBinder, WithHeadingRow, WithValidation
            {
                public function __construct(private EntitlementImport $parent) {}

                public function headingRow(): int
                {
                    return $this->parent->headingRow();
                }

                public function isEmptyWhen(array $row): bool
                {
                    return $this->parent->isEmptyWhen($row);
                }

                public function prepareForValidation(array $data, int $index): array
                {
                    return $this->parent->prepareForValidation($data, $index);
                }

                public function collection(Collection $rows): void
                {
                    $this->parent->collection($rows);
                }

                public function rules(): array
                {
                    return $this->parent->rules();
                }
            },
        ];
    }

    public function headingRow(): int
    {
        return 4;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isEmptyWhen(array $row): bool
    {
        $hasCode = trim((string) ($row['entitlement_code'] ?? $row['prodi_level'] ?? '')) !== '';
        $hasLevel = trim((string) ($row['student_level'] ?? $row['tipe'] ?? '')) !== '';
        $hasGen = trim((string) ($row['generation'] ?? $row['angkatan'] ?? '')) !== '';

        return ! ($hasCode || $hasLevel || $hasGen);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForValidation(array $data, int $index): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $trimmed = trim($value);
                $data[$key] = $trimmed === '' ? null : $trimmed;
            }
        }

        return $data;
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
        return $rows->filter(function ($row): bool {
            $hasCode = ! empty($row['entitlement_code'] ?? $row['prodi_level'] ?? null);
            $hasLevel = ! empty($row['student_level'] ?? $row['tipe'] ?? null);

            return $hasCode && $hasLevel;
        })->count();
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->filter(function ($row): bool {
            $arr = $row instanceof Collection ? $row->toArray() : (array) $row;

            return ! $this->isEmptyWhen($arr);
        })->values();

        $this->totalRows = $rows->count();
        $this->importedCount = 0;

        if ($rows->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($rows) {
            $allGenerations = StudentGeneration::query()->get();
            $generationLookup = [];
            foreach ($allGenerations as $gen) {
                $generationLookup[strtolower(trim((string) $gen->name))] = $gen;
                $generationLookup[strtolower(trim((string) $gen->code))] = $gen;
                $generationLookup[strtolower(trim((string) $gen->label))] = $gen;
            }
            $fallbackGeneration = $allGenerations->first();

            $itemIndex = $this->buildItemIndex();

            $studentsByLevel = Student::query()
                ->whereNotNull('entitlement_code')
                ->get(['generation_id', 'student_level', 'entitlement_code'])
                ->groupBy(fn (Student $student): string => $student->generation_id.'|'.$student->student_level);

            $now = now();
            $entitlements = [];
            $entitlementItems = [];

            foreach ($rows as $row) {
                $rawAngkatan = strtolower(trim((string) ($row['generation'] ?? $row['angkatan'] ?? '')));
                $rawProdiLevel = strtolower(trim((string) ($row['entitlement_code'] ?? $row['prodi_level'] ?? '')));
                $rawType = (string) ($row['student_level'] ?? $row['tipe'] ?? '');

                $generation = ($rawAngkatan !== '' ? ($generationLookup[$rawAngkatan] ?? null) : null)
                    ?? ($rawProdiLevel !== '' ? ($generationLookup[$rawProdiLevel] ?? null) : null)
                    ?? $fallbackGeneration;

                if (! $generation) {
                    continue;
                }

                $studentLevel = $this->resolveStudentLevel($rawType);

                $explicitCode = strtoupper(trim((string) ($row['entitlement_code'] ?? $row['prodi_level'] ?? '')));
                $levelCodes = ($studentsByLevel->get($generation->id.'|'.$studentLevel) ?? collect())
                    ->pluck('entitlement_code')
                    ->unique()
                    ->values();

                if ($explicitCode !== '' && $levelCodes->contains($explicitCode)) {
                    $codes = collect([$explicitCode]);
                } elseif ($explicitCode !== '' && preg_match('/^[A-Z0-9_-]{3,}$/', $explicitCode) === 1) {
                    $codes = collect([$explicitCode]);
                } else {
                    $codes = $levelCodes;
                }

                if ($codes->isEmpty()) {
                    continue;
                }

                $this->importedCount++;
                $prodiLabel = (string) ($row['entitlement_code'] ?? $row['prodi_level'] ?? '');
                $description = "Hak barang {$studentLevel} {$prodiLabel} ({$generation->label})";
                $itemColumns = collect($row)->except([
                    'generation', 'entitlement_code', 'student_level',
                    'angkatan', 'prodi_level', 'tipe',
                ]);

                foreach ($codes as $code) {
                    $key = $generation->id.'|'.$code.'|'.$studentLevel;

                    $entitlements[$key] = [
                        'generation_id' => $generation->id,
                        'code' => $code,
                        'student_level' => $studentLevel,
                        'description' => $description,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    foreach ($itemColumns as $itemName => $quantity) {
                        if (empty($quantity) || (int) $quantity <= 0) {
                            continue;
                        }

                        $item = $this->findItemByName((string) $itemName, $itemIndex);
                        if (! $item) {
                            continue;
                        }

                        $entitlementItems[$key.'|'.$item->id] = [
                            'generation_id' => $generation->id,
                            'code' => $code,
                            'student_level' => $studentLevel,
                            'item_id' => $item->id,
                            'quantity' => (int) $quantity,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            if ($entitlements === []) {
                return;
            }

            Entitlement::upsert(
                array_values($entitlements),
                ['generation_id', 'code', 'student_level'],
                ['description', 'is_active', 'updated_at']
            );

            $codes = array_values(array_unique(array_column($entitlements, 'code')));

            $entitlementIds = Entitlement::query()
                ->whereIn('code', $codes)
                ->get(['id', 'generation_id', 'code', 'student_level'])
                ->keyBy(fn (Entitlement $entitlement): string => $entitlement->generation_id.'|'.$entitlement->code.'|'.$entitlement->student_level);

            $rowsToUpsert = [];

            foreach ($entitlementItems as $row) {
                $entitlement = $entitlementIds->get($row['generation_id'].'|'.$row['code'].'|'.$row['student_level']);

                if (! $entitlement) {
                    continue;
                }

                $rowsToUpsert[] = [
                    'entitlement_id' => $entitlement->id,
                    'item_id' => $row['item_id'],
                    'quantity' => $row['quantity'],
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at'],
                ];
            }

            if ($rowsToUpsert !== []) {
                EntitlementItem::upsert(
                    $rowsToUpsert,
                    ['entitlement_id', 'item_id'],
                    ['quantity', 'updated_at']
                );
            }
        });
    }

    private function resolveStudentLevel(string $rawType): string
    {
        $type = strtolower(trim($rawType));

        return match (true) {
            str_contains($type, 'year 1 sem 1') || str_contains($type, 'y1s1') || str_contains($type, 'freshman') => 'Y1S1',
            str_contains($type, 'year 1 sem 2') || str_contains($type, 'y1s2') => 'Y1S2',
            str_contains($type, 'year 2 sem 1') || str_contains($type, 'year 2 sem 3') || str_contains($type, 'y2s1') || str_contains($type, 'y2s3') => 'Y2S1',
            str_contains($type, 'year 2 sem 2') || str_contains($type, 'year 2 sem 4') || str_contains($type, 'y2s2') || str_contains($type, 'y2s4') => 'Y2S2',
            str_contains($type, 'year 3 sem 1') || str_contains($type, 'y3s1') => 'Y3S1',
            str_contains($type, 'year 3 sem 2') || str_contains($type, 'y3s2') => 'Y3S2',
            str_contains($type, 'year 4 sem 1') || str_contains($type, 'y4s1') => 'Y4S1',
            str_contains($type, 'year 4 sem 2') || str_contains($type, 'y4s2') => 'Y4S2',
            str_contains($type, 'graduated') || str_contains($type, 'lulus') => 'graduated',
            str_contains($type, 'continuing') => 'Y2S1',
            default => throw new \InvalidArgumentException("Student level '{$rawType}' tidak dikenali pada import hak barang."),
        };
    }

    /**
     * Build an in-memory lookup that mirrors the previous SQL matching order:
     * exact name, then shortest name containing the value, then shortest category.
     *
     * @return array{exact: array<string, Item>, contains: array<int, array{name: string, item: Item}>, categories: array<int, array{label: string, item: Item}>}
     */
    private function buildItemIndex(): array
    {
        $items = Item::query()->with('category')->get(['id', 'name', 'category_id']);

        $exact = [];
        $contains = [];
        $categories = [];

        foreach ($items as $item) {
            $name = strtolower(trim((string) $item->name));
            $exact[$name] ??= $item;
            $contains[] = ['name' => $name, 'item' => $item];

            $label = strtolower(trim((string) $item->category?->label));

            if ($label !== '') {
                $categories[] = ['label' => $label, 'item' => $item];
            }
        }

        usort($contains, fn (array $a, array $b): int => strlen($a['name']) <=> strlen($b['name']));
        usort($categories, fn (array $a, array $b): int => strlen((string) $a['item']->name) <=> strlen((string) $b['item']->name));

        return ['exact' => $exact, 'contains' => $contains, 'categories' => $categories];
    }

    /**
     * @param  array{exact: array<string, Item>, contains: array<int, array{name: string, item: Item}>, categories: array<int, array{label: string, item: Item}>}  $index
     */
    protected function findItemByName(string $name, array $index): ?Item
    {
        $normalized = strtolower(trim(str_replace('_', ' ', $name)));

        if ($normalized === '') {
            return null;
        }

        if (isset($index['exact'][$normalized])) {
            return $index['exact'][$normalized];
        }

        foreach ($index['contains'] as $candidate) {
            if (str_contains($candidate['name'], $normalized)) {
                return $candidate['item'];
            }
        }

        foreach ($index['categories'] as $candidate) {
            if (str_contains($candidate['label'], $normalized)) {
                return $candidate['item'];
            }
        }

        return null;
    }

    public function rules(): array
    {
        return [
            'entitlement_code' => ['required_without:prodi_level', 'nullable', 'string'],
            'prodi_level' => ['required_without:entitlement_code', 'nullable', 'string'],
            'student_level' => ['required_without:tipe', 'nullable', 'string'],
            'tipe' => ['required_without:student_level', 'nullable', 'string'],
        ];
    }
}
