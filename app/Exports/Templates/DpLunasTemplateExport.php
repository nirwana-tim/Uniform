<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Models\StudentLevel;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DpLunasTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        return [
            ['4112714201240001', 'Budi Santoso', 'S1 Keperawatan', 'Y1S1', '2025/2026 Ganjil', 'Paid'],
        ];
    }

    public function headings(): array
    {
        return [
            'NIM *',
            'Student Name *',
            'Study Program *',
            'Student Level *',
            'Period *',
            'Payment Status *',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 6;

        $this->setTitle($sheet, 'ELIGIBILITY / PAYMENT STATUS IMPORT TEMPLATE', $colCount);
        $this->setSubtitle($sheet, 'Period format: YYYY/YYYY Ganjil or Genap (e.g. 2025/2026 Ganjil). Payment Status: Paid / Unpaid.', $colCount);

        $sheet->mergeCells('A3:F3');
        $sheet->setCellValue('A3', 'Example: 4112714201240001 | Budi Santoso | S1 Keperawatan | Y1S1 | 2025/2026 Ganjil | Paid');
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
            'A' => 22, 'B' => 30, 'C' => 22, 'D' => 14, 'E' => 20, 'F' => 16,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter('A'.$headerRow.':F'.$headerRow);

        $sheet->getStyle('A5:A2000')
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);

        $sheet->setCellValueExplicit('A5', (string) $sheet->getCell('A5')->getValue(), DataType::TYPE_STRING);

        $sheet->getComment('A4')->getText()->createTextRun(
            "Text Format (@). When copying NIM >=16 digits from another file, use Paste Values or prefix with apostrophe (')."
        );

        $this->setDropdown($sheet, 'D5:D2000', StudentLevel::pluck('kode')->toArray());
        $this->setDropdown($sheet, 'F5:F2000', ['Paid', 'Unpaid']);

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
