<?php

namespace App\Imports;

use App\Models\Item;
use App\Models\ItemPrice;
use Illuminate\Support\Carbon;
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
use PhpOffice\PhpSpreadsheet\Shared\Date;

class ItemPriceImport extends StringValueBinder implements ToCollection, WithCustomValueBinder, WithHeadingRow, WithMultipleSheets
{
    private int $importedCount = 0;

    private int $totalRows = 0;

    public function sheets(): array
    {
        $parent = $this;

        return [
            0 => new class($parent) extends StringValueBinder implements ToCollection, WithCustomValueBinder, WithHeadingRow
            {
                public function __construct(private ItemPriceImport $parent) {}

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
            $codes = array_values(array_unique(array_filter(array_column($records, 'kode_barang'))));

            if ($codes === []) {
                return;
            }

            $itemIds = Item::query()->whereIn('code', $codes)->pluck('id', 'code');

            $now = now();
            $rowsWithHpp = [];
            $rowsWithoutHpp = [];

            foreach ($records as $record) {
                $itemId = $itemIds[$record['kode_barang']] ?? null;
                if (! $itemId) {
                    continue;
                }

                $effectiveDate = $record['tanggal_efektif']
                    ?: $this->resolveEffectiveDate($record['tahun_akademik'] ?? null);

                $dedupeKey = $itemId.'|'.$effectiveDate;
                $rowData = [
                    'item_id' => $itemId,
                    'academic_year' => $record['tahun_akademik'],
                    'effective_date' => $effectiveDate,
                    'selling_price' => $record['harga_jual'],
                    'hpp' => $record['hpp'] ?? 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($record['has_hpp']) {
                    unset($rowsWithoutHpp[$dedupeKey]);
                    $rowsWithHpp[$dedupeKey] = $rowData;
                } else {
                    unset($rowsWithHpp[$dedupeKey]);
                    $rowsWithoutHpp[$dedupeKey] = $rowData;
                }
            }

            $this->importedCount = count($rowsWithHpp) + count($rowsWithoutHpp);

            if ($rowsWithoutHpp !== []) {
                ItemPrice::upsert(
                    array_values($rowsWithoutHpp),
                    ['item_id', 'effective_date'],
                    ['academic_year', 'selling_price', 'updated_at']
                );
            }

            if ($rowsWithHpp !== []) {
                ItemPrice::upsert(
                    array_values($rowsWithHpp),
                    ['item_id', 'effective_date'],
                    ['academic_year', 'selling_price', 'hpp', 'updated_at']
                );
            }
        });
    }

    private function resolveEffectiveDate(?string $tahunAkademik): string
    {
        if (! $tahunAkademik) {
            return now()->startOfYear()->toDateString();
        }

        if (preg_match('/^(\d{2,4})\s*\/\s*(\d{2,4})(?:\s+(ganjil|genap))?$/i', trim($tahunAkademik), $matches)) {
            $startYear = (int) $matches[1];
            $startYear = $startYear < 100 ? 2000 + $startYear : $startYear;
            $endYear = (int) $matches[2];
            $endYear = $endYear < 100 ? 2000 + $endYear : $endYear;
            $term = isset($matches[3]) ? strtolower($matches[3]) : null;

            return $term === 'genap' ? "{$endYear}-01-01" : "{$startYear}-07-01";
        }

        $trimmed = trim($tahunAkademik);
        if (preg_match('/^\d{4}$/', $trimmed) === 1) {
            return "{$trimmed}-01-01";
        }

        if (preg_match('/[-\\/a-zA-Z]/', $trimmed) === 1) {
            $timestamp = strtotime($trimmed);

            if ($timestamp !== false) {
                return date('Y-m-d', $timestamp);
            }
        }

        return now()->startOfYear()->toDateString();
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

            $kodeBarang = $this->clean($values['item_code'] ?? $values['kode_barang'] ?? null);
            $tahunAkademik = $this->clean($values['academic_year'] ?? $values['tahun_akademik'] ?? null);
            $rawDate = $values['effective_date'] ?? $values['tanggal_efektif'] ?? $values['tgl_efektif'] ?? null;
            $tanggalEfektif = $this->parseDate($rawDate);
            $hargaJual = $this->parseDecimal($values['selling_price_idr'] ?? $values['selling_price'] ?? $values['harga_jual'] ?? $values['harga_jual_rp'] ?? null);
            $hpp = $this->parseDecimal($values['cogs_hpp_idr'] ?? $values['hpp_idr'] ?? $values['hpp'] ?? $values['hpp_rp'] ?? null);

            if ($kodeBarang === null && $hargaJual === null && $tahunAkademik === null) {
                continue;
            }

            $records[] = [
                'row' => $index + $this->headingRow() + 1,
                'kode_barang' => $kodeBarang,
                'tahun_akademik' => $tahunAkademik,
                'raw_tanggal_efektif' => $rawDate,
                'tanggal_efektif' => $tanggalEfektif,
                'harga_jual' => $hargaJual,
                'has_hpp' => $hpp !== null,
                'hpp' => $hpp ?? 0,
            ];
        }

        return $records;
    }

    private function validateRecords(array &$records): array
    {
        $failures = [];
        $codes = array_filter(array_map(fn ($r) => $r['kode_barang'], $records));
        $validCodes = $codes !== [] ? Item::whereIn('code', $codes)->pluck('code')->flip() : collect();

        foreach ($records as &$record) {
            $rules = [
                'kode_barang' => ['required', 'string', 'max:100'],
                'tahun_akademik' => ['required', 'string', 'max:30'],
                'harga_jual' => ['required', 'numeric', 'min:0'],
                'hpp' => ['nullable', 'numeric', 'min:0'],
            ];

            $validator = Validator::make($record, $rules);

            if ($record['kode_barang'] !== null && ! $validCodes->has($record['kode_barang'])) {
                $validator->errors()->add('kode_barang', 'Kode barang tidak ditemukan di database.');
            }

            if (filled($record['raw_tanggal_efektif']) && $record['tanggal_efektif'] === null) {
                $validator->errors()->add('tanggal_efektif', 'Format Tanggal Efektif tidak valid. Gunakan format YYYY-MM-DD.');
            }

            foreach ($validator->errors()->messages() as $attribute => $messages) {
                $failures[] = new Failure($record['row'], $attribute, $messages, $record);
            }
        }

        return $failures;
    }

    private function parseDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        if (is_numeric($value) && (float) $value > 0) {
            try {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                // fallback to string parsing
            }
        }

        $text = trim((string) $value);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd-m-y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $text);
                if ($date !== false) {
                    return $date->toDateString();
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        try {
            return Carbon::parse($text)->toDateString();
        } catch (\Throwable) {
            return null;
        }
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

    private function parseDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === '-') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) preg_replace('/^Rp\.?\s*/i', '', trim((string) $value)));
        $isNegative = str_starts_with($text, '-');
        $unsigned = trim((string) preg_replace('/^Rp\.?\s*/i', '', ltrim($text, '+-')));

        if (str_contains($unsigned, ',')) {
            $lastComma = strrpos($unsigned, ',');
            $lastDot = strrpos($unsigned, '.');
            if ($lastDot === false || $lastComma > $lastDot) {
                $unsigned = str_replace('.', '', $unsigned);
                $unsigned = str_replace(',', '.', $unsigned);
            } else {
                $unsigned = str_replace(',', '', $unsigned);
            }
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $unsigned)) {
            $unsigned = str_replace('.', '', $unsigned);
        }

        $cleaned = preg_replace('/[^0-9.]/', '', $unsigned);

        if ($cleaned === null || $cleaned === '') {
            return null;
        }

        return $isNegative ? -(float) $cleaned : (float) $cleaned;
    }
}
