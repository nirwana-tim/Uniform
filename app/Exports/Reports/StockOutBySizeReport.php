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
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockOutBySizeReport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles
{
    use Exportable;

    /** @var list<string> */
    private array $sizes = [];

    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    public function __construct(
        private ?string $category = null,
        private ?string $startDate = null,
        private ?string $endDate = null
    ) {
        $summary = app(ReportService::class)->getStockOutBySizeSummary(
            $this->category,
            $this->startDate,
            $this->endDate
        );

        $this->sizes = $summary['sizes'];

        $no = 1;
        foreach ($summary['rows'] as $row) {
            $line = [
                $no++,
                $this->sanitizeCell($row['item_code']),
                $this->sanitizeCell($row['item_name']),
                $this->sanitizeCell($row['category_code']),
            ];

            foreach ($this->sizes as $size) {
                $line[] = (int) ($row['counts_by_size'][$size] ?? 0);
            }

            $line[] = (int) $row['total_out'];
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
            ['No', 'Kode Barang', 'Nama Barang', 'Kategori'],
            $this->sizes,
            ['Total Keluar']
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

        $this->setTitle($sheet, 'RINGKASAN PENGELUARAN STOK PER UKURAN (STOCK OUT BY SIZE)', $colCount);
        $this->setSubtitle($sheet, 'Kategori: '.($this->category ?: 'Semua').' | Periode: '.($this->startDate ?: 'Awal').' s/d '.($this->endDate ?: now()->format('d/m/Y')), $colCount);

        $this->applyHeaderStyle($sheet, $headerRow, $colCount);
        if ($lastRow >= $dataStart) {
            $this->applyDataStyle($sheet, $dataStart, $lastRow, $colCount);
            $totalRow = $lastRow + 1;
            $this->applyTotalStyle($sheet, $totalRow, $colCount);
            $sheet->setCellValue('A'.$totalRow, 'TOTAL');

            for ($c = 5; $c <= $colCount; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $sheet->setCellValue($colLetter.$totalRow, '=SUM('.$colLetter.$dataStart.':'.$colLetter.$lastRow.')');
                $this->setFormatNumber($sheet, $colLetter, $dataStart, $totalRow);
            }
        }

        $widths = ['A' => 6, 'B' => 20, 'C' => 34, 'D' => 12];
        for ($c = 5; $c <= $colCount; $c++) {
            $widths[Coordinate::stringFromColumnIndex($c)] = $c === $colCount ? 15 : 10;
        }
        $this->setColumnWidths($sheet, $widths);

        $sheet->freezePane('A'.($headerRow + 1));

        return null;
    }
}
