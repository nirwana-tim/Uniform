<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Services\Master\ItemPriceService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HargaTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        return [
            ['UNF-L-SCB-02', '', '2026/2027', '2026-07-01', 190000],
        ];
    }

    public function headings(): array
    {
        return [
            'Item Code *',
            'Item Name',
            'Academic Year *',
            'Effective Date *',
            'Selling Price (IDR) *',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 5;

        $this->setTitle($sheet, 'ITEM SELLING PRICE IMPORT TEMPLATE', $colCount);
        $this->setSubtitle($sheet, 'Academic Year: 2025/2026, 2026/2027, etc. Effective Date: YYYY-MM-DD. COGS / HPP is calculated automatically via warehouse FIFO.', $colCount);

        $sheet->mergeCells('A3:E3');
        $sheet->setCellValue('A3', 'Example: UNF-L-SCB-02 | (Optional Item Name) | 2026/2027 | 2026-07-01 | 190000');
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
            'A' => 22, 'B' => 38, 'C' => 20, 'D' => 20, 'E' => 22,
        ]);

        $this->setFormatRupiah($sheet, 'E', $dataStart, $dataEnd);

        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter('A'.$headerRow.':E'.$headerRow);

        $academicYears = app(ItemPriceService::class)->academicYearOptions();
        if ($academicYears !== []) {
            $this->setDropdown($sheet, 'C5:C500', $academicYears);
        }

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
