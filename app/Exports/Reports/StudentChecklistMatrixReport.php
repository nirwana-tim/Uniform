<?php

namespace App\Exports\Reports;

use App\Exports\BaseExport;
use App\Services\ReportService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentChecklistMatrixReport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles
{
    use Exportable;

    /** @var array<string, string> */
    private array $itemColumns = [];

    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    public function __construct(
        private ?string $period = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null
    ) {
        $matrix = app(ReportService::class)->getStudentChecklistMatrix(
            $this->period,
            $this->studyProgramId,
            $this->generationId
        );

        $this->itemColumns = $matrix['columns'];

        $no = 1;
        foreach ($matrix['rows'] as $row) {
            $line = [
                $no++,
                $this->sanitizeCell($row['nim']),
                $this->sanitizeCell($row['name']),
                $this->sanitizeCell($row['study_program']),
                $this->sanitizeCell($row['period'] ?? '-'),
                $this->sanitizeCell($row['student_level_label']),
            ];

            foreach (array_keys($this->itemColumns) as $colKey) {
                $line[] = $row['marks'][$colKey] ?? 'N/A';
            }

            $line[] = $this->sanitizeCell($row['status_label']);
            $this->rows[] = $line;
        }
    }

    public function startCell(): string
    {
        return 'A4';
    }

    public function headings(): array
    {
        return array_merge(
            ['No', 'NIM', 'Nama Mahasiswa', 'Prodi', 'Periode SY', 'Tingkat'],
            array_values($this->itemColumns),
            ['Status Akhir']
        );
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = count($this->headings());
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + count($this->rows) - 1;

        $this->setTitle($sheet, 'MATRIKS CHECKLIST PENGAMBILAN SERAGAM MAHASISWA', $colCount);
        $this->setSubtitle($sheet, 'Periode SY: '.($this->period ?: 'Semua').' | Keterangan: ✓ = Sudah Ambil, — = Belum Ambil, N/A = Bukan Hak', $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);

            if ($colCount > 7) {
                $firstCheckCol = Coordinate::stringFromColumnIndex(7);
                $lastCheckCol = Coordinate::stringFromColumnIndex($colCount - 1);
                $sheet->getStyle($firstCheckCol.$dataStart.':'.$lastCheckCol.$lastRow)
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
        }

        $widths = ['A' => 6, 'B' => 20, 'C' => 28, 'D' => 22, 'E' => 18, 'F' => 16];
        for ($c = 7; $c <= $colCount; $c++) {
            $widths[Coordinate::stringFromColumnIndex($c)] = $c === $colCount ? 22 : 16;
        }
        $this->setColumnWidths($sheet, $widths);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
