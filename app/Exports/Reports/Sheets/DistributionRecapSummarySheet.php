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

class DistributionRecapSummarySheet extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    public function __construct(
        private ?string $period = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null
    ) {
        $summary = app(ReportService::class)->getDistributionRecap(
            $this->period,
            $this->studyProgramId,
            $this->generationId
        );

        $no = 1;
        foreach ($summary as $row) {
            $eligible = (int) $row->total_eligible;
            $received = (int) $row->total_received;
            $notReceived = (int) $row->not_received;
            $progress = $eligible > 0 ? round($received / $eligible, 4) : 0;

            $this->rows[] = [
                $no++,
                $this->sanitizeCell($row->study_program_name),
                $eligible,
                $received,
                $notReceived,
                $progress,
            ];
        }
    }

    public function title(): string
    {
        return 'Ringkasan per Prodi';
    }

    public function startCell(): string
    {
        return 'A4';
    }

    public function headings(): array
    {
        return [
            'No',
            'Program Studi',
            'Eligible',
            'Sudah Menerima',
            'Belum Menerima',
            'Progress (%)',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 6;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + count($this->rows) - 1;

        $this->setTitle($sheet, 'RINGKASAN REKAP PEMBAGIAN PER PROGRAM STUDI', $colCount);
        $this->setSubtitle($sheet, 'Periode SY: '.($this->period ?: 'Semua Periode'), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);

        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);

            $totalRow = $lastRow + 1;
            $this->applyTotalStyle($sheet, $totalRow, $colCount);

            $sheet->setCellValue('A'.$totalRow, 'TOTAL');
            $sheet->setCellValue('C'.$totalRow, '=SUM(C'.$dataStart.':C'.$lastRow.')');
            $sheet->setCellValue('D'.$totalRow, '=SUM(D'.$dataStart.':D'.$lastRow.')');
            $sheet->setCellValue('E'.$totalRow, '=SUM(E'.$dataStart.':E'.$lastRow.')');
            $sheet->setCellValue('F'.$totalRow, '=IF(C'.$totalRow.'>0,D'.$totalRow.'/C'.$totalRow.',0)');

            $this->setFormatNumber($sheet, 'C', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'D', $dataStart, $totalRow);
            $this->setFormatNumber($sheet, 'E', $dataStart, $totalRow);
            $sheet->getStyle('F'.$dataStart.':F'.$totalRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);
            $sheet->getStyle('C'.$dataStart.':F'.$totalRow)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 32, 'C' => 14, 'D' => 18, 'E' => 18, 'F' => 15,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
