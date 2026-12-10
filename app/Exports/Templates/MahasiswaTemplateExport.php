<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Models\ItemSize;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MahasiswaTemplateExport extends BaseExport implements FromArray, WithHeadings, WithStyles, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'NIM *',
            'Full Name *',
            'Study Program *',
            'Gender *',
            'Shirt Size *',
            'Shoe Size *',
            'Campus Email',
            'Personal Email',
            'Student Level',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 9;
        $this->applyHeaderStyle($sheet, 1, $colCount);

        $this->setColumnWidths($sheet, [
            'A' => 22, 'B' => 30, 'C' => 25, 'D' => 16,
            'E' => 16, 'F' => 16, 'G' => 30, 'H' => 25, 'I' => 18,
        ]);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:I1');

        $sheet->getStyle('A2:A2000')
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);

        $sheet->getComment('A1')->getText()->createTextRun(
            "Text Format (@). Example: 4112714201240001 | Budi Santoso | S1 Teknologi Informasi | L | L | 42. When copying NIM >=16 digits from another file, use Paste Values or prefix with apostrophe (') so Excel keeps the trailing digit."
        );

        $this->setDropdown($sheet, 'D2:D2000', ['L', 'P']);
        $this->setDropdown($sheet, 'E2:E2000', ItemSize::where('is_baju', true)->pluck('label')->toArray());
        $this->setDropdown($sheet, 'F2:F2000', ItemSize::where('is_sepatu', true)->pluck('label')->toArray());
        $this->setDropdown($sheet, 'I2:I2000', ['Freshman', 'Continuing', 'Y1S1', 'Y1S2', 'Y2S1', 'Y2S2', 'Y3S1', 'Y3S2', 'Y4S1', 'Y4S2']);

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
