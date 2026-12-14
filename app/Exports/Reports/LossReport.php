<?php

namespace App\Exports\Reports;

use App\Exports\BaseExport;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LossReport extends BaseExport implements FromCollection, WithCustomStartCell, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $row = 0;

    public function __construct(
        private ?string $period = null,
        private ?string $category = null
    ) {}

    public function startCell(): string
    {
        return 'A4';
    }

    public function collection(): Collection
    {
        $fifoMovementSub = DB::table('stock_movements')
            ->select(
                'reference_id',
                'item_id',
                DB::raw('COALESCE(variant_id, 0) as variant_key'),
                DB::raw('SUM(quantity * hpp) / NULLIF(SUM(quantity), 0) as fifo_hpp')
            )
            ->where('reference_type', StockOpname::class)
            ->where('type', 'OUT')
            ->whereNull('deleted_at')
            ->groupBy('reference_id', 'item_id', DB::raw('COALESCE(variant_id, 0)'));

        $rowHppSql = 'COALESCE(NULLIF(fifo_mov.fifo_hpp, 0), NULLIF(stock_balances.last_hpp, 0), items.hpp, 0)';
        $lossQtySql = 'CASE WHEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) < 0 THEN (stock_opname_items.system_quantity - stock_opname_items.physical_quantity) ELSE 0 END';
        $surplusQtySql = 'CASE WHEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) > 0 THEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) ELSE 0 END';

        $query = StockOpnameItem::select(
            'items.name as item_name',
            'item_categories.label as category_name',
            'item_categories.code as category_code',
            DB::raw("COALESCE(SUM(CASE WHEN ({$lossQtySql}) > 0 THEN ({$lossQtySql}) * ({$rowHppSql}) ELSE 0 END) / NULLIF(SUM({$lossQtySql}), 0), AVG(NULLIF(fifo_mov.fifo_hpp, 0)), AVG(NULLIF(stock_balances.last_hpp, 0)), MAX(items.hpp), 0) as hpp"),
            DB::raw("SUM({$lossQtySql}) as qty_loss"),
            DB::raw("SUM({$surplusQtySql}) as qty_surplus"),
            DB::raw("SUM(({$lossQtySql}) * ({$rowHppSql})) as total_loss_value"),
            DB::raw("SUM(({$surplusQtySql}) * ({$rowHppSql})) as total_surplus_value"),
            DB::raw('COUNT(DISTINCT stock_opname_items.stock_opname_id) as opname_count')
        )
            ->join('items', 'stock_opname_items.item_id', '=', 'items.id')
            ->leftJoin('item_categories', 'items.category_id', '=', 'item_categories.id')
            ->leftJoinSub($fifoMovementSub, 'fifo_mov', function ($join) {
                $join->on('fifo_mov.reference_id', '=', 'stock_opname_items.stock_opname_id')
                    ->on('fifo_mov.item_id', '=', 'stock_opname_items.item_id')
                    ->whereRaw('fifo_mov.variant_key = COALESCE(stock_opname_items.variant_id, 0)');
            })
            ->leftJoin('stock_balances', function ($join) {
                $join->on('stock_balances.item_id', '=', 'stock_opname_items.item_id')
                    ->whereRaw('COALESCE(stock_balances.variant_id, 0) = COALESCE(stock_opname_items.variant_id, 0)');
            })
            ->whereHas('stockOpname', function ($q) {
                $q->where('status', 'approved');
                if ($this->period) {
                    $q->where('period', $this->period);
                }
            })
            ->groupBy('items.id', 'items.name', 'item_categories.label', 'item_categories.code')
            ->orderBy('item_categories.code')
            ->orderBy('items.name');

        if ($this->category) {
            $query->where('item_categories.code', $this->category);
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'No',
            'Item / Kategori',
            'QTY Loss',
            'HPP Satuan (Rp)',
            'Total Loss (Rp)',
            'QTY Surplus',
            'Total Surplus (Rp)',
            'Net Loss (Rp)',
        ];
    }

    public function map($item): array
    {
        $this->row++;
        $hpp = (float) ($item->hpp ?? 0);

        $totalLoss = (float) ($item->total_loss_value ?? ($item->qty_loss * $hpp));
        $totalSurplus = (float) ($item->total_surplus_value ?? ($item->qty_surplus * $hpp));
        $netLoss = $totalSurplus - $totalLoss;

        return [
            $this->row,
            $this->sanitizeCell($item->item_name.' ('.($item->category_name ?? '-').')'),
            $item->qty_loss,
            $hpp,
            $totalLoss,
            $item->qty_surplus,
            $totalSurplus,
            $netLoss,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 8;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + $this->row - 1;

        $this->setTitle($sheet, 'LAPORAN SUSUT STOK (LOSS/GAIN)', $colCount);
        $this->setSubtitle($sheet, 'Periode: '.($this->period ?? 'Semua Periode'), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);

        for ($i = $dataStart; $i <= $lastRow; $i++) {
            $netLoss = $sheet->getCell('H'.$i)->getValue();
            if (is_numeric($netLoss)) {
                if ($netLoss > 0) {
                    $sheet->getStyle('H'.$i)->getFont()->getColor()->setRGB('006600');
                } elseif ($netLoss < 0) {
                    $sheet->getStyle('H'.$i)->getFont()->getColor()->setRGB('CC0000');
                }
            }

            $totalLoss = $sheet->getCell('E'.$i)->getValue();
            if (is_numeric($totalLoss) && $totalLoss > 0) {
                $sheet->getStyle('E'.$i)->getFont()->getColor()->setRGB('CC0000');
            }

            $totalSurplus = $sheet->getCell('G'.$i)->getValue();
            if (is_numeric($totalSurplus) && $totalSurplus > 0) {
                $sheet->getStyle('G'.$i)->getFont()->getColor()->setRGB('006600');
            }
        }

        if ($lastRow >= $dataStart) {
            $totalRow = $lastRow + 1;
            $this->applyTotalStyle($sheet, $totalRow, $colCount);

            $sheet->setCellValue('A'.$totalRow, 'GRAND TOTAL');
            $sheet->setCellValue('C'.$totalRow, '=SUM(C'.$dataStart.':C'.$lastRow.')');
            $sheet->setCellValue('E'.$totalRow, '=SUM(E'.$dataStart.':E'.$lastRow.')');
            $sheet->setCellValue('F'.$totalRow, '=SUM(F'.$dataStart.':F'.$lastRow.')');
            $sheet->setCellValue('G'.$totalRow, '=SUM(G'.$dataStart.':G'.$lastRow.')');
            $sheet->setCellValue('H'.$totalRow, '=SUM(H'.$dataStart.':H'.$lastRow.')');

            $this->setFormatRupiah($sheet, 'D', $dataStart, $totalRow);
            $this->setFormatRupiah($sheet, 'E', $dataStart, $totalRow);
            $this->setFormatRupiah($sheet, 'G', $dataStart, $totalRow);
            $this->setFormatRupiah($sheet, 'H', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'C', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'F', $dataStart, $totalRow);
        }

        $this->setColumnWidths($sheet, [
            'A' => 5, 'B' => 35, 'C' => 12, 'D' => 18,
            'E' => 18, 'F' => 12, 'G' => 18, 'H' => 18,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
