<?php

namespace App\Exports\Reports\Sheets;

use App\Exports\BaseExport;
use App\Services\ReportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DistributionStudentAuditSheet extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    public function __construct(
        private ?string $period = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null,
        private ?string $search = null,
        private ?string $pickupStatus = null
    ) {
        $details = app(ReportService::class)->getStudentDistributionRecapDetails(
            $this->period,
            $this->studyProgramId,
            $this->generationId,
            $this->search,
            $this->pickupStatus
        );

        $no = 1;
        foreach ($details as $row) {
            $progress = ($row['entitled_total_qty'] ?? 0) > 0
                ? ($row['taken_total_qty'].'/'.$row['entitled_total_qty'].' ('.$row['completion_percent'].'%)')
                : ($row['taken_total_qty'] > 0 ? $row['taken_total_qty'].' pcs' : '0');

            $this->rows[] = [
                $no++,
                $this->sanitizeCell($row['nim']),
                $this->sanitizeCell($row['name']),
                $this->sanitizeCell($row['student_status']),
                $this->sanitizeCell($row['study_program_name']),
                $this->sanitizeCell($row['period']),
                $this->sanitizeCell($row['student_level_label']),
                $row['pickup_time'] ?: '-',
                $this->sanitizeCell($row['entitled_summary'] ?: '-'),
                $this->sanitizeCell($row['received_summary'] ?: '-'),
                $this->sanitizeCell($row['missing_summary'] ?: '-'),
                $progress,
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
            'Tingkat',
            'Tanggal & Jam Ambil',
            'Hak Barang (Entitlement)',
            'Sudah Diterima',
            'Belum Diterima (Sisa)',
            'Progress',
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
        $colCount = 14;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + count($this->rows) - 1;

        $this->setTitle($sheet, 'REKAP PEMBAGIAN & MONITORING ENTITLEMENT PER MAHASISWA', $colCount);
        $this->setSubtitle($sheet, 'Periode SY: '.($this->period ?: 'Semua').' | Perbandingan Hak Entitlement vs Sudah Diterima vs Belum Diterima.', $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getStyle('A'.$dataStart.':N'.$lastRow)
                ->getAlignment()
                ->setVertical(Alignment::VERTICAL_TOP)
                ->setWrapText(true);
            $sheet->getStyle('L'.$dataStart.':N'.$lastRow)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 26, 'D' => 16, 'E' => 22,
            'F' => 18, 'G' => 16, 'H' => 18, 'I' => 34, 'J' => 34,
            'K' => 34, 'L' => 16, 'M' => 18, 'N' => 14,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
