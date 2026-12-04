<?php

namespace App\Exports;

use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CredentialsExport extends BaseExport implements FromCollection, WithCustomStartCell, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    public function __construct(
        private array $students,
    ) {}

    public function startCell(): string
    {
        return 'A4';
    }

    public function collection(): Enumerable
    {
        return collect($this->students);
    }

    public function headings(): array
    {
        return ['NIM', 'Nama Mahasiswa', 'Email', 'Password'];
    }

    public function map($student): array
    {
        $email = $student->resolveNotificationEmail() ?? $student->email_kampus ?? $student->email_pribadi ?? '-';
        $password = $student->resolved_password ?? '';

        return [
            $this->sanitizeCell($student->nim),
            $this->sanitizeCell($student->name),
            $this->sanitizeCell($email),
            $this->sanitizeCell($password),
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 4;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + count($this->students) - 1;

        $this->setTitle($sheet, 'DAFTAR KREDENSIAL AKUN MAHASISWA', $colCount);
        $this->setSubtitle($sheet, 'Rahasia — Diekspor pada: '.now()->format('d/m/Y H:i'), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('A'.$dataStart.':A'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $this->setColumnWidths($sheet, [
            'A' => 22, 'B' => 30, 'C' => 32, 'D' => 26,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
