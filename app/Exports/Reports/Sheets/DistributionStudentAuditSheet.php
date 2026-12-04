<?php

namespace App\Exports\Reports\Sheets;

use App\Exports\BaseExport;
use App\Services\ReportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DistributionStudentAuditSheet extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    public function __construct(
        private ?string $period = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null
    ) {
        $details = app(ReportService::class)->getStudentDistributionRecapDetails(
            $this->period,
            $this->studyProgramId,
            $this->generationId
        );

        $no = 1;
        foreach ($details as $row) {
            $this->rows[] = [
                $no++,
                $this->sanitizeCell($row['nim']),
                $this->sanitizeCell($row['name']),
                $this->sanitizeCell($row['student_status']),
                $this->sanitizeCell($row['study_program_name']),
                $this->sanitizeCell($row['period']),
                $this->sanitizeCell($row['student_level_label']),
                $row['pickup_time'] ?: '-',
                $this->sanitizeCell($row['items_summary'] ?: '-'),
                $this->sanitizeCell($row['status_label']),
                $row['is_backlog_claim'] ? 'Ya (Backlog)' : 'Reguler',
            ];
        }
    }

    public function title(): string
    {
        return 'Rincian per Mahasiswa';
    }

    public function startCell(): string
    {
        return 'A4';
    }

    public function headings(): array
    {
        return [
            'No',
            'NIM',
            'Nama Mahasiswa',
            'Status Mahasiswa',
            'Program Studi',
            'Periode SY',
            'Tingkat Saat Ambil',
            'Tanggal & Jam Ambil',
            'Barang & Ukuran Diterima',
            'Status Pengambilan',
            'Jenis Klaim',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 11;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + count($this->rows) - 1;

        $this->setTitle($sheet, 'REKAP PEMBAGIAN & AUDIT HISTORIS PER MAHASISWA', $colCount);
        $this->setSubtitle($sheet, 'Periode SY: '.($this->period ?: 'Semua').' | Data historis mahasiswa Non-Aktif / DO tetap terjaga utuh.', $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 26, 'D' => 16, 'E' => 22,
            'F' => 18, 'G' => 18, 'H' => 20, 'I' => 38, 'J' => 18, 'K' => 14,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
