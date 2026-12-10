<?php

namespace App\Exports;

use App\Models\Student;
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

class StudentExport extends BaseExport implements FromQuery, WithChunkReading, WithCustomStartCell, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $row = 0;

    public function __construct(
        private ?string $search = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null,
    ) {}

    public function startCell(): string
    {
        return 'A4';
    }

    public function query(): Builder
    {
        $query = Student::with(['studyProgram.faculty', 'generation', 'studentLevel', 'activeSizeProfile', 'eligibilityRecords']);

        if ($this->search) {
            $search = str_replace(['%', '_'], ['\%', '\_'], $this->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nim', 'like', "%{$search}%");
            });
        }

        if ($this->studyProgramId) {
            $query->where('study_program_id', $this->studyProgramId);
        }

        if ($this->generationId) {
            $query->where('generation_id', $this->generationId);
        }

        return $query->orderBy('id', 'desc');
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
            'Gender',
            'Program Studi',
            'Fakultas',
            'Angkatan',
            'Tingkat / Level',
            'Ukuran Baju',
            'Ukuran Sepatu',
            'Status Kuliah',
            'Status Eligibility',
            'Email Kampus',
            'Email Pribadi',
            'Status Akun',
        ];
    }

    public function map($student): array
    {
        $this->row++;
        $latestElig = $student->eligibilityRecords;
        $eligibilityLabel = $latestElig
            ? (($latestElig->is_eligible ? 'Eligible' : 'Not Eligible').' ('.$latestElig->period.')')
            : 'Belum Diatur';

        return [
            $this->row,
            $this->sanitizeCell($student->nim),
            $this->sanitizeCell($student->name),
            $this->sanitizeCell($student->gender_label),
            $this->sanitizeCell($student->studyProgram?->name ?? '-'),
            $this->sanitizeCell($student->studyProgram?->faculty?->name ?? '-'),
            $this->sanitizeCell($student->generation?->label ?? '-'),
            $this->sanitizeCell($student->student_level_label),
            $this->sanitizeCell($student->activeSizeProfile?->baju_size ?? '-'),
            $this->sanitizeCell($student->activeSizeProfile?->sepatu_size ?? '-'),
            $this->sanitizeCell($student->status_label),
            $this->sanitizeCell($eligibilityLabel),
            $this->sanitizeCell($student->email_kampus ?? '-'),
            $this->sanitizeCell($student->email_pribadi ?? '-'),
            $student->user_id ? 'Aktif' : 'Belum Dibuat',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 15;
        $headerRow = $this->headerRow();
        $dataStart = $this->dataStartRow();
        $lastRow = $dataStart + $this->row - 1;

        $this->setTitle($sheet, 'DATA MASTER MAHASISWA', $colCount);
        $this->setSubtitle($sheet, 'Diekspor pada: '.now()->format('d/m/Y H:i'), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 28, 'D' => 14, 'E' => 24,
            'F' => 22, 'G' => 16, 'H' => 18, 'I' => 14, 'J' => 14,
            'K' => 16, 'L' => 26, 'M' => 28, 'N' => 26, 'O' => 14,
        ]);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
