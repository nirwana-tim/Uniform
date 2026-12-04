<?php

namespace App\Exports;

use App\Models\DistributionItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DistributionReportExport extends BaseExport implements FromQuery, WithChunkReading, WithCustomStartCell, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $row = 0;

    public function __construct(
        private ?string $period = null
    ) {}

    public function startCell(): string
    {
        return 'A4';
    }

    public function query(): Builder
    {
        $query = DistributionItem::with([
            'item',
            'variant',
            'transaction.student' => fn ($q) => $q->withTrashed()->with('studyProgram'),
            'transaction.schedule',
        ])
            ->join('distribution_transactions', 'distribution_items.transaction_id', '=', 'distribution_transactions.id')
            ->leftJoin('distribution_schedules', 'distribution_transactions.schedule_id', '=', 'distribution_schedules.id')
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->select(
                'distribution_items.*',
                'distribution_transactions.status as transaction_status',
                'distribution_transactions.pickup_time'
            );

        if ($this->period) {
            $query->where(function ($sub) {
                $sub->where('distribution_transactions.period', $this->period)
                    ->orWhere('distribution_transactions.entitlement_period', $this->period)
                    ->orWhere('distribution_schedules.period', $this->period);
            });
        }

        return $query->orderBy('distribution_transactions.created_at')->orderBy('distribution_items.id');
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return [
            'No',
            'NIM',
            'Nama Mahasiswa',
            'Status Mahasiswa',
            'Prodi',
            'Periode SY',
            'Tingkat Saat Ambil',
            'Item',
            'Ukuran Diharapkan',
            'Ukuran Diberikan',
            'Jumlah',
            'Status',
            'Waktu Ambil',
        ];
    }

    public function map($item): array
    {
        $this->row++;
        $tx = $item->transaction;
        $student = $tx?->student;

        $studentStatus = 'Aktif';
        if ($student?->trashed()) {
            $studentStatus = 'Dihapus / DO';
        } elseif ($student && $student->status !== 'active') {
            $studentStatus = $student->status_label;
        }

        $periodLabel = $tx?->period ?: ($tx?->schedule?->period ?: '-');

        return [
            $this->row,
            $this->sanitizeCell($tx?->display_student_nim ?? '-'),
            $this->sanitizeCell($tx?->display_student_name ?? '-'),
            $this->sanitizeCell($studentStatus),
            $this->sanitizeCell($tx?->display_study_program ?? '-'),
            $this->sanitizeCell($periodLabel),
            $this->sanitizeCell($tx?->student_level_label ?? '-'),
            $this->sanitizeCell($item->item->name ?? '-'),
            $this->sanitizeCell($item->expected_size ?? '-'),
            $this->sanitizeCell($item->actual_size ?? $item->variant?->size_label ?? '-'),
            $item->quantity,
            $item->transaction_status,
            $item->pickup_time ? Carbon::parse($item->pickup_time)->format('d/m/Y H:i') : '-',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 13;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + $this->row - 1;

        $this->setTitle($sheet, 'LAPORAN REKAP PEMBAGIAN', $colCount);
        $filterText = $this->period ? 'Periode SY: '.$this->period : 'Semua Periode';
        $this->setSubtitle($sheet, $filterText, $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $this->setColumnWidths($sheet, [
            'A' => 5, 'B' => 18, 'C' => 28, 'D' => 16, 'E' => 22,
            'F' => 18, 'G' => 18, 'H' => 32, 'I' => 16, 'J' => 16,
            'K' => 10, 'L' => 14, 'M' => 18,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
