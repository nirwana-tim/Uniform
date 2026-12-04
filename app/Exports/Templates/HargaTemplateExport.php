<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Services\Master\ItemPriceService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HargaTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        return [
            ['UNF-L-SCB-02', '', '2026/2027', '2026-07-01', 190000],
            ['UNF-P-SCB-02', '', '2026/2027', '2026-07-01', 190000],
            ['SHO-L-CLG-02', '', '2026/2027', '2026-07-01', 350000],
            ['KTM-U-KTM-01', '', '2026/2027', '2026-07-01', 0],
            ['KIT-U-NUR-06', '', '2026/2027', '2026-07-01', 500000],
        ];
    }

    public function headings(): array
    {
        return [
            'Kode Barang *',
            'Nama Barang',
            'Tahun Akademik *',
            'Tanggal Efektif *',
            'Harga Jual (Rp) *',
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $colCount = 5;

        $this->setTitle($sheet, 'TEMPLATE IMPORT HARGA JUAL BARANG', $colCount);
        $this->setSubtitle($sheet, 'Tahun Akademik: 2025/2026, 2026/2027, dst. Tanggal Efektif: YYYY-MM-DD. HPP dihitung otomatis dari FIFO gudang.', $colCount);

        $sheet->mergeCells('A3:E3');
        $sheet->setCellValue('A3', 'Contoh Format: UNF-L-SCB-02 | (Nama Kosong) | 2026/2027 | 2026-07-01 | 190000');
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

        $dataStart = $this->dataStartRow();
        $dataEnd = 1000;

        $this->setColumnWidths($sheet, [
            'A' => 22, 'B' => 38, 'C' => 20, 'D' => 20, 'E' => 22,
        ]);

        $this->setFormatRupiah($sheet, 'E', $dataStart, $dataEnd);

        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter('A'.$headerRow.':E'.$headerRow);

        $academicYears = app(ItemPriceService::class)->academicYearOptions();
        if ($academicYears !== []) {
            $this->setDropdown($sheet, 'C5:C500', $academicYears);
        }

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
