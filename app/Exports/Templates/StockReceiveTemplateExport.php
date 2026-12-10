<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Models\Item;
use App\Models\Vendor;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockReceiveTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        return [
            ['UNF-L-SCB-02', 'UNF-L-SCB-02-03', 100, 150000, 'CV Seragam Makmur', '2026-07-01', 'SJ-001', ''],
        ];
    }

    public function headings(): array
    {
        return [
            'Item Code *',
            'Size SKU',
            'Qty *',
            'Unit Cost / HPP (IDR) *',
            'Vendor Name *',
            'Receive Date *',
            'Reference No. *',
            'Notes',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 8;

        $this->setTitle($sheet, 'STOCK RECEIVE IMPORT TEMPLATE', $colCount);
        $this->setSubtitle($sheet, 'Item Code: UNF-L-SCB-02. Size SKU: UNF-L-SCB-02-03 (blank if All Size). Receive Date: YYYY-MM-DD. Reference No. is required.', $colCount);

        $sheet->mergeCells('A3:H3');
        $sheet->setCellValue('A3', 'Example: UNF-L-SCB-02 | UNF-L-SCB-02-03 | 100 | 150000 | CV Seragam Makmur | 2026-07-01 | SJ-001 | (optional)');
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

        $dataStart = $this->dataStartRow();
        $dataEnd = 1000;

        $this->setColumnWidths($sheet, [
            'A' => 22, 'B' => 24, 'C' => 10, 'D' => 20,
            'E' => 24, 'F' => 16, 'G' => 16, 'H' => 30,
        ]);

        $this->setFormatRupiah($sheet, 'D', $dataStart, $dataEnd);
        $this->setFormatNumber($sheet, 'C', $dataStart, $dataEnd);

        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter('A'.$headerRow.':'.$lastCol.$headerRow);

        $this->setDropdown($sheet, 'A5:A500', Item::pluck('code')->toArray());
        $this->setDropdown($sheet, 'E5:E500', Vendor::pluck('name')->toArray());

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
