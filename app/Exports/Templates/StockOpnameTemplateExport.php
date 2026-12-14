<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Models\Item;
use App\Models\ItemVariant;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockOpnameTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        return [
            ['UNF-L-SCB-02', 'M', 50],
        ];
    }

    public function headings(): array
    {
        return [
            'Item Code *',
            'Size *',
            'Physical Qty *',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 3;

        $this->setTitle($sheet, 'STOCK OPNAME IMPORT TEMPLATE', $colCount);
        $this->setSubtitle($sheet, 'Item Code: UNF-L-SCB-02. Size: S/M/L/XL (or All Size). Physical Qty: actual counted stock in warehouse.', $colCount);

        $sheet->mergeCells('A3:C3');
        $sheet->setCellValue('A3', 'Example: UNF-L-SCB-02 | M | 50');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => '888888'], 'size' => 10],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);

        $headerRow = $this->headerRow();
        $this->applyHeaderStyle($sheet, $headerRow, $colCount);

        $this->setColumnWidths($sheet, [
            'A' => 22,
            'B' => 20,
            'C' => 18,
        ]);

        $dataStart = $this->dataStartRow();
        $dataEnd = 1000;
        $this->setFormatNumber($sheet, 'C', $dataStart, $dataEnd);

        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter('A'.$headerRow.':'.$lastCol.$headerRow);

        $this->setDropdown($sheet, 'A5:A500', Item::pluck('code')->toArray());
        $this->setDropdown($sheet, 'B5:B500', ItemVariant::distinct()->pluck('size_label')->toArray());

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
