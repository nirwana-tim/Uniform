<?php

namespace App\Imports;

use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Validators\Failure;
use Maatwebsite\Excel\Validators\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class StockOpnameImport extends StringValueBinder implements SkipsEmptyRows, ToCollection, WithCustomValueBinder, WithHeadingRow, WithMultipleSheets, WithValidation
{
    protected ?int $stockOpnameId;

    /** @var array<string, mixed>|null */
    protected ?array $newBatchAttributes;

    private int $importedCount = 0;

    private int $totalRows = 0;

    /** @var array<int, string>|null */
    private ?array $itemCodes = null;

    public function sheets(): array
    {
        $parent = $this;

        return [
            0 => new class($parent) extends StringValueBinder implements SkipsEmptyRows, ToCollection, WithCustomValueBinder, WithHeadingRow, WithValidation
            {
                public function __construct(private StockOpnameImport $parent) {}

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
     * @param  array<string, mixed>|null  $newBatchAttributes
     */
    public function __construct(?int $stockOpnameId = null, ?array $newBatchAttributes = null)
    {
        $this->stockOpnameId = $stockOpnameId;
        $this->newBatchAttributes = $newBatchAttributes;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isEmptyWhen(array $row): bool
    {
        foreach (['item_code', 'kode_barang', 'size', 'ukuran', 'varian_ukuran', 'physical_qty', 'quantity_fisik'] as $key) {
            if (array_key_exists($key, $row) && trim((string) ($row[$key] ?? '')) !== '') {
                return false;
            }
        }

        return true;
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

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getTotalRows(): int
    {
        return $this->totalRows;
    }

    public function countRows(Collection $rows): int
    {
        return $rows->filter(function ($row): bool {
            $arr = $row instanceof Collection ? $row->toArray() : (array) $row;

            return ! $this->isEmptyWhen($arr);
        })->count();
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->filter(function ($row): bool {
            $arr = $row instanceof Collection ? $row->toArray() : (array) $row;

            return ! $this->isEmptyWhen($arr);
        })->values();

        $this->totalRows = $rows->count();

        if ($rows->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($rows) {
            if ($this->stockOpnameId) {
                $batch = StockOpname::whereKey($this->stockOpnameId)->lockForUpdate()->firstOrFail();
                if ($batch->status === 'approved') {
                    throw new \RuntimeException('Batch stock opname sudah di-approve dan tidak dapat diubah.');
                }
            } else {
                if (! is_array($this->newBatchAttributes)) {
                    throw new \InvalidArgumentException('Atribut batch stock opname baru tidak tersedia.');
                }
                $batch = StockOpname::create($this->newBatchAttributes);
                $this->stockOpnameId = $batch->id;
            }

            $codes = $rows->map(fn ($row) => $row['item_code'] ?? $row['kode_barang'] ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $items = Item::query()
                ->with('variants')
                ->whereIn('code', $codes)
                ->get()
                ->keyBy('code');

            $balances = StockBalance::query()
                ->whereIn('item_id', $items->pluck('id'))
                ->get()
                ->keyBy(fn (StockBalance $balance): string => $balance->item_id.'-'.$balance->variant_id);

            $now = now();
            $upsertsByKey = [];
            $failures = [];

            foreach ($rows as $index => $row) {
                $itemCode = $row['item_code'] ?? $row['kode_barang'] ?? null;
                $item = $items->get($itemCode);
                if (! $item) {
                    continue;
                }

                $variantLabel = trim((string) ($row['size'] ?? $row['ukuran'] ?? $row['varian_ukuran'] ?? ''));
                $variantLabelLower = strtolower($variantLabel);
                $variant = $item->variants->first(
                    fn ($candidate) => strtolower((string) $candidate->size_label) === $variantLabelLower
                        || strtolower((string) $candidate->size) === $variantLabelLower
                );

                if (! $variant) {
                    $attr = isset($row['size']) ? 'size' : (isset($row['ukuran']) ? 'ukuran' : 'varian_ukuran');
                    $failures[] = new Failure(
                        (int) $index + $this->headingRow() + 1,
                        $attr,
                        ["Ukuran '{$variantLabel}' tidak ditemukan pada barang {$item->code}."],
                        $row instanceof Collection ? $row->toArray() : (array) $row
                    );

                    continue;
                }

                $physicalQty = (int) ($row['physical_qty'] ?? $row['quantity_fisik'] ?? 0);
                $balance = $balances->get($item->id.'-'.$variant->id);
                $dedupeKey = $this->stockOpnameId.'-'.$item->id.'-'.$variant->id;

                $upsertsByKey[$dedupeKey] = [
                    'stock_opname_id' => $this->stockOpnameId,
                    'item_id' => $item->id,
                    'variant_id' => $variant->id,
                    'system_quantity' => (int) ($balance?->quantity ?? 0),
                    'physical_quantity' => $physicalQty,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($failures !== []) {
                throw new ValidationException(
                    IlluminateValidationException::withMessages([]),
                    $failures
                );
            }

            $upserts = array_values($upsertsByKey);
            $this->importedCount = count($upserts);

            if ($upserts !== []) {
                StockOpnameItem::upsert(
                    $upserts,
                    ['stock_opname_id', 'item_id', 'variant_id'],
                    ['system_quantity', 'physical_quantity', 'updated_at']
                );
                if ($batch->status === 'draft') {
                    $batch->update(['status' => 'counted']);
                }
            }
        });
    }

    public function rules(): array
    {
        $this->itemCodes ??= Item::query()->pluck('code')->all();

        return [
            'item_code' => ['required_without:kode_barang', 'nullable', 'string', Rule::in($this->itemCodes)],
            'kode_barang' => ['required_without:item_code', 'nullable', 'string', Rule::in($this->itemCodes)],
            'size' => ['required_without_all:ukuran,varian_ukuran', 'nullable', 'string'],
            'ukuran' => ['required_without_all:size,varian_ukuran', 'nullable', 'string'],
            'varian_ukuran' => ['required_without_all:size,ukuran', 'nullable', 'string'],
            'physical_qty' => ['required_without:quantity_fisik', 'nullable', 'integer', 'min:0'],
            'quantity_fisik' => ['required_without:physical_qty', 'nullable', 'integer', 'min:0'],
        ];
    }
}
