<?php

namespace App\Exports\Reports;

use App\Exports\BaseExport;
use App\Models\DistributionTransaction;
use App\Models\Item;
use App\Models\RetailSale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockReceive;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockCardReport extends BaseExport implements FromQuery, WithChunkReading, WithCustomStartCell, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $row = 0;

    private int $runningBalance = 0;

    /** @var array<string, string> */
    private array $referenceCache = [];

    public function __construct(
        private string $itemCode,
        private ?string $startDate = null,
        private ?string $endDate = null
    ) {
        $itemIds = Item::where('code', $this->itemCode)->pluck('id');

        if ($this->startDate) {
            $startDateTime = Carbon::parse($this->startDate)->startOfDay();
            $inBefore = StockMovement::whereIn('item_id', $itemIds)
                ->where('created_at', '<', $startDateTime)
                ->where('type', 'IN')
                ->sum('quantity');
            $outBefore = StockMovement::whereIn('item_id', $itemIds)
                ->where('created_at', '<', $startDateTime)
                ->where('type', 'OUT')
                ->sum('quantity');
            $this->runningBalance = (int) ($inBefore - $outBefore);
        }

        $this->preloadReferences($itemIds);
    }

    /**
     * Batch-load human-readable document numbers once to avoid N+1 queries during export mapping.
     *
     * @param  Collection<int, int|string>  $itemIds
     */
    private function preloadReferences(Collection $itemIds): void
    {
        if ($itemIds->isEmpty()) {
            return;
        }

        $refs = StockMovement::whereIn('item_id', $itemIds)
            ->when($this->startDate, fn ($q) => $q->where('created_at', '>=', Carbon::parse($this->startDate)->startOfDay()))
            ->when($this->endDate, fn ($q) => $q->where('created_at', '<=', Carbon::parse($this->endDate)->endOfDay()))
            ->whereNotNull('reference_type')
            ->whereNotNull('reference_id')
            ->select('reference_type', 'reference_id')
            ->distinct()
            ->get()
            ->groupBy('reference_type');

        if ($receiveIds = $refs->get(StockReceive::class)?->pluck('reference_id')->all()) {
            $receives = StockReceive::withTrashed()->whereIn('id', $receiveIds)->pluck('reference_number', 'id');
            foreach ($receiveIds as $id) {
                $padded = str_pad((string) $id, 4, '0', STR_PAD_LEFT);
                $this->referenceCache[StockReceive::class.':'.$id] = (string) (($receives[$id] ?? null) ?: 'SR-'.$padded);
            }
        }

        if ($opnameIds = $refs->get(StockOpname::class)?->pluck('reference_id')->all()) {
            $opnames = StockOpname::whereIn('id', $opnameIds)->pluck('reference_number', 'id');
            foreach ($opnameIds as $id) {
                $padded = str_pad((string) $id, 4, '0', STR_PAD_LEFT);
                $this->referenceCache[StockOpname::class.':'.$id] = (string) (($opnames[$id] ?? null) ?: 'SO-'.$padded);
            }
        }

        if ($retailIds = $refs->get(RetailSale::class)?->pluck('reference_id')->all()) {
            $sales = RetailSale::withTrashed()->whereIn('id', $retailIds)->pluck('invoice_number', 'id');
            foreach ($retailIds as $id) {
                $padded = str_pad((string) $id, 4, '0', STR_PAD_LEFT);
                $this->referenceCache[RetailSale::class.':'.$id] = (string) (($sales[$id] ?? null) ?: 'POS-'.$padded);
            }
        }
    }

    public function startCell(): string
    {
        return 'A4';
    }

    public function query(): Builder
    {
        $movements = StockMovement::with('item', 'variant')
            ->whereIn('item_id', Item::where('code', $this->itemCode)->pluck('id'))
            ->orderBy('created_at')
            ->orderBy('id');

        if ($this->startDate) {
            $movements->where('created_at', '>=', Carbon::parse($this->startDate)->startOfDay());
        }
        if ($this->endDate) {
            $movements->where('created_at', '<=', Carbon::parse($this->endDate)->endOfDay());
        }

        return $movements;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return [
            'No',
            'Tanggal',
            'Referensi',
            'Deskripsi',
            'Ukuran',
            'Masuk (IN)',
            'Keluar (OUT)',
            'HPP Satuan (Rp)',
            'Total HPP (Rp)',
            'Saldo Akhir',
        ];
    }

    public function map($movement): array
    {
        $this->row++;

        if ($movement->type === 'IN') {
            $in = $movement->quantity;
            $out = 0;
            $this->runningBalance += $in;
        } else {
            $in = 0;
            $out = $movement->quantity;
            $this->runningBalance -= $out;
        }

        $hpp = $movement->hpp ?? $movement->item?->hpp ?? 0;
        $sizeLabel = $movement->variant?->size_label ?: $movement->variant?->size ?: '-';

        return [
            $this->row,
            $movement->created_at?->format('d/m/Y') ?? '-',
            $this->sanitizeCell($this->formatHumanReference($movement)),
            $this->sanitizeCell($movement->notes ?? ($movement->type === 'IN' ? 'Penerimaan Stok' : 'Pengeluaran Stok')),
            $this->sanitizeCell($sizeLabel),
            $in,
            $out,
            $hpp,
            $hpp * max($in, $out),
            $this->runningBalance,
        ];
    }

    /**
     * Poin 11: Format human-readable document numbers instead of PHP class names (`App\Models\...`).
     */
    public function formatHumanReference(StockMovement $movement): string
    {
        $refType = (string) ($movement->reference_type ?? '');
        $refId = (int) ($movement->reference_id ?? 0);

        if ($refType === '' && $refId === 0) {
            return '-';
        }

        $cacheKey = $refType.':'.$refId;
        if (isset($this->referenceCache[$cacheKey])) {
            return $this->referenceCache[$cacheKey];
        }

        $padded = str_pad((string) $refId, 4, '0', STR_PAD_LEFT);

        $label = match ($refType) {
            StockReceive::class => StockReceive::withTrashed()->whereKey($refId)->value('reference_number') ?: 'SR-'.$padded,
            DistributionTransaction::class => 'DST-'.$padded,
            StockOpname::class => StockOpname::whereKey($refId)->value('reference_number') ?: 'SO-'.$padded,
            RetailSale::class => RetailSale::withTrashed()->whereKey($refId)->value('invoice_number') ?: 'POS-'.$padded,
            default => str_contains($refType, '\\') ? 'DOC-'.$padded : ($refType ?: 'DOC').'-'.$padded,
        };

        return $this->referenceCache[$cacheKey] = (string) $label;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 10;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + $this->row - 1;

        $this->setTitle($sheet, 'KARTU STOK', $colCount);
        $this->setSubtitle($sheet, 'Barang: '.$this->itemCode
            .' | '.($this->startDate ?? 'Awal').' - '.($this->endDate ?? now()->format('d/m/Y')), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);

        if ($lastRow >= $dataStart) {
            $totalRow = $lastRow + 1;
            $this->applyTotalStyle($sheet, $totalRow, $colCount);

            $sheet->setCellValue('A'.$totalRow, 'TOTAL');
            $sheet->setCellValue('F'.$totalRow, '=SUM(F'.$dataStart.':F'.$lastRow.')');
            $sheet->setCellValue('G'.$totalRow, '=SUM(G'.$dataStart.':G'.$lastRow.')');
            $sheet->setCellValue('I'.$totalRow, '=SUM(I'.$dataStart.':I'.$lastRow.')');

            $this->setFormatRupiah($sheet, 'H', $dataStart, $totalRow);
            $this->setFormatRupiah($sheet, 'I', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'F', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'G', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'J', $dataStart, $totalRow);
        }

        $this->setColumnWidths($sheet, [
            'A' => 5, 'B' => 14, 'C' => 22, 'D' => 34, 'E' => 12,
            'F' => 14, 'G' => 14, 'H' => 16, 'I' => 16, 'J' => 14,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
