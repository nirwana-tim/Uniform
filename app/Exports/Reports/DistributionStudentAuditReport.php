<?php

namespace App\Exports\Reports;

use App\Exports\Reports\Sheets\DistributionRecapSummarySheet;
use App\Exports\Reports\Sheets\DistributionStudentAuditSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class DistributionStudentAuditReport implements Export, WithMultipleSheets
{
    use Exportable;

    public function __construct(
        private ?string $period = null,
        private ?int $studyProgramId = null,
        private ?int $generationId = null
    ) {}

    public function sheets(): array
    {
        return [
            new DistributionRecapSummarySheet($this->period, $this->studyProgramId, $this->generationId),
            new DistributionStudentAuditSheet($this->period, $this->studyProgramId, $this->generationId),
        ];
    }

    /**
     * Convenience accessor for the per-student audit rows (Sheet 2).
     *
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return (new DistributionStudentAuditSheet($this->period, $this->studyProgramId, $this->generationId))->array();
    }
}
