<?php

namespace App\Exports\Templates;

use App\Exports\BaseExport;
use App\Models\Item;
use App\Models\StudentGeneration;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HakBarangTemplateExport extends BaseExport implements FromArray, WithCustomStartCell, WithHeadings, WithStyles, WithTitle
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function array(): array
    {
        $items = Item::whereHas('entitlementItems')->orWhere('is_active', true)->orderBy('name')->pluck('name');
        $itemCols = array_fill(0, $items->count(), 0);
        $sampleGen = StudentGeneration::orderByDesc('code')->first()?->label ?? 'SY 25/26';

        return [
            array_merge([$sampleGen, 'Y1S1FHSKEP', 'Freshman'], $itemCols),
        ];
    }

    public function headings(): array
    {
        $items = Item::whereHas('entitlementItems')->orWhere('is_active', true)->orderBy('name')->pluck('name');

        return array_merge(
            ['Generation *', 'Entitlement Code *', 'Student Level *'],
            $items->toArray()
        );
    }

    public function styles(Worksheet $sheet): ?array
    {
        $items = Item::whereHas('entitlementItems')->orWhere('is_active', true)->orderBy('name')->pluck('name');
        $colCount = 3 + $items->count();

        $this->setTitle($sheet, 'ITEM ENTITLEMENT IMPORT TEMPLATE', $colCount);
        $this->setSubtitle($sheet, 'Enter Generation (e.g. 2526 or 2025/2026), Entitlement Code (e.g. Y1S1FHSKEP), Student Level (Freshman / Continuing / Y1S1..graduated), and qty per item (0 if none).', $colCount);

        $headerRow = $this->headerRow();
        $this->applyHeaderStyle($sheet, $headerRow, $colCount);

        $widths = ['A' => 18, 'B' => 24, 'C' => 16];
        for ($i = 0; $i < $items->count(); $i++) {
            $colLetter = Coordinate::stringFromColumnIndex(4 + $i);
            $widths[$colLetter] = max(12, min(20, strlen((string) $items[$i]) + 4));
        }
        $this->setColumnWidths($sheet, $widths);

        $sheet->freezePane('A'.($headerRow + 1));
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setAutoFilter('A'.$headerRow.':'.$lastCol.$headerRow);

        $generationLabels = StudentGeneration::orderByDesc('code')->get()->map(fn (StudentGeneration $g): string => $g->label)->unique()->values()->toArray();
        if ($generationLabels !== []) {
            $this->setDropdown($sheet, 'A5:A500', $generationLabels);
        }
        $this->setDropdown($sheet, 'C5:C500', ['Freshman', 'Continuing']);

        return null;
    }

    public function title(): string
    {
        return 'Data';
    }
}
