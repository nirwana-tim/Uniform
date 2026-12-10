<?php

namespace App\Http\Controllers;

use App\Exports\DistributionReportExport;
use App\Exports\GpmReportExport;
use App\Exports\InventoryReportExport;
use App\Exports\Reports\DistributionStudentAuditReport;
use App\Exports\Reports\LossReport;
use App\Exports\Reports\SizeRecapReport;
use App\Exports\Reports\StockCardReport;
use App\Exports\Reports\StockOpnameReport;
use App\Exports\Reports\StockOutBySizeReport;
use App\Exports\Reports\StockReport;
use App\Exports\Reports\StudentChecklistMatrixReport;
use App\Models\DistributionSchedule;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockOpname;
use App\Models\StudentGeneration;
use App\Models\StudyProgram;
use App\Services\Finance\EligibilityService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        $periods = collect(app(EligibilityService::class)->availablePeriods())
            ->merge(
                DistributionSchedule::select('period')
                    ->whereNotNull('period')
                    ->distinct()
                    ->pluck('period')
            )
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();
        $stockOpnames = collect(cache()->remember('report-stock-opnames', 3600, fn () => StockOpname::orderBy('created_at', 'desc')->pluck('period', 'id')->all()));
        $opnamePeriods = StockOpname::query()
            ->where('status', 'approved')
            ->whereNotNull('period')
            ->distinct()
            ->orderByDesc('period')
            ->pluck('period');
        $items = collect(cache()->remember('report-items', 3600, fn () => Item::orderBy('name', 'asc')->pluck('code', 'code')->all()));
        $categories = ItemCategory::hydrate(cache()->remember('report-categories', 3600, fn () => ItemCategory::orderBy('code', 'asc')->get(['code', 'label'])->toArray()));
        $generations = StudentGeneration::hydrate(cache()->remember('report-generations', 3600, fn () => StudentGeneration::orderBy('name', 'asc')->get()->toArray()));
        $studyPrograms = StudyProgram::hydrate(cache()->remember('report-study-programs', 3600, fn () => StudyProgram::orderBy('name', 'asc')->get()->toArray()));

        return view('report.index', compact('periods', 'stockOpnames', 'opnamePeriods', 'items', 'categories', 'generations', 'studyPrograms'));
    }

    public function sizeRecap(Request $request): BinaryFileResponse
    {
        $request->validate([
            'generation_id' => 'nullable|integer|exists:student_generations,id',
            'study_program_id' => 'nullable|integer|exists:study_programs,id',
        ]);

        $levelId = $request->input('generation_id');
        $prodiId = $request->input('study_program_id');
        $filename = 'Laporan_Rekap_Kebutuhan_Ukuran.xlsx';

        return Excel::download(new SizeRecapReport($levelId, $prodiId), $filename);
    }

    public function distribution(Request $request): BinaryFileResponse
    {
        $request->validate([
            'period' => 'nullable|string|max:50',
        ]);

        $period = $request->input('period');
        $filename = 'Laporan_Distribusi'.($period ? '_'.$this->sanitizeFilenameSegment($period) : '').'.xlsx';

        return Excel::download(new DistributionReportExport($period), $filename);
    }

    public function inventory(Request $request): BinaryFileResponse
    {
        $request->validate([
            'category' => 'nullable|string|max:30',
        ]);

        $category = $request->input('category');
        $filename = 'Laporan_Inventory'.($category ? '_'.$this->sanitizeFilenameSegment($category) : '').'.xlsx';

        return Excel::download(new InventoryReportExport($category), $filename);
    }

    public function gpm(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|string|max:50',
            'category' => 'nullable|string|exists:item_categories,code',
            'item_id' => 'nullable|integer|exists:items,id',
            'item_code' => 'nullable|string|exists:items,code',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $period = filled($validated['period'] ?? null) ? trim($validated['period']) : null;
        $category = filled($validated['category'] ?? null) ? trim($validated['category']) : null;
        $itemId = ! empty($validated['item_id']) ? (int) $validated['item_id'] : null;
        if (! $itemId && filled($validated['item_code'] ?? null)) {
            $itemId = Item::where('code', trim($validated['item_code']))->value('id');
        }
        $startDate = filled($validated['start_date'] ?? null) ? trim($validated['start_date']) : null;
        $endDate = filled($validated['end_date'] ?? null) ? trim($validated['end_date']) : null;

        $parts = ['Laporan_GPM'];
        if ($period) {
            $parts[] = $this->sanitizeFilenameSegment($period);
        }
        if ($category) {
            $parts[] = $this->sanitizeFilenameSegment($category);
        }
        if ($itemId) {
            $item = Item::find($itemId);
            if ($item) {
                $parts[] = $this->sanitizeFilenameSegment($item->code);
            }
        }
        if ($startDate && $endDate) {
            $parts[] = "{$startDate}_sd_{$endDate}";
        } elseif ($startDate) {
            $parts[] = "dari_{$startDate}";
        } elseif ($endDate) {
            $parts[] = "sd_{$endDate}";
        }
        $filename = implode('_', $parts).'.xlsx';

        return Excel::download(new GpmReportExport($period, $category, $startDate, $endDate, $itemId), $filename);
    }

    public function stock(Request $request): BinaryFileResponse
    {
        $request->validate([
            'category' => 'nullable|string',
            'gender' => 'nullable|string|in:L,P,U',
        ]);

        $filename = 'Laporan_Stok_Inventaris.xlsx';

        return Excel::download(
            new StockReport($request->input('category'), $request->input('gender')),
            $filename
        );
    }

    public function stockOpname(Request $request): BinaryFileResponse
    {
        $request->validate([
            'stock_opname_id' => ['required', 'integer', 'exists:stock_opnames,id'],
        ]);

        /** @var StockOpname $stockOpname */
        $stockOpname = StockOpname::findOrFail($request->input('stock_opname_id'));
        $filename = 'Laporan_Stok_Opname_'.$this->sanitizeFilenameSegment((string) $stockOpname->reference_number).'.xlsx';

        return Excel::download(new StockOpnameReport($stockOpname), $filename);
    }

    public function stockCard(Request $request): BinaryFileResponse
    {
        $request->validate([
            'item_code' => ['required', 'string', 'exists:items,code'],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        $filename = 'Kartu_Stok_'.$this->sanitizeFilenameSegment((string) $request->input('item_code')).'.xlsx';

        return Excel::download(
            new StockCardReport(
                $request->input('item_code'),
                $request->input('start_date'),
                $request->input('end_date')
            ),
            $filename
        );
    }

    public function distributionRecap(Request $request): View|JsonResponse|BinaryFileResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|string|max:50',
            'study_program_id' => 'nullable|integer|exists:study_programs,id',
            'generation_id' => 'nullable|integer|exists:student_generations,id',
            'q' => 'nullable|string|max:100',
            'pickup_status' => 'nullable|string|in:completed,partial,unclaimed,incomplete',
            'export' => 'nullable|boolean',
        ]);

        $period = filled($validated['period'] ?? null) ? trim((string) $validated['period']) : null;
        $studyProgramId = ! empty($validated['study_program_id']) ? (int) $validated['study_program_id'] : null;
        $generationId = ! empty($validated['generation_id']) ? (int) $validated['generation_id'] : null;
        $search = filled($validated['q'] ?? null) ? trim((string) $validated['q']) : null;
        $pickupStatus = filled($validated['pickup_status'] ?? null) ? trim((string) $validated['pickup_status']) : null;

        if ($request->boolean('export')) {
            $filename = 'Rekap_Audit_Mahasiswa'.($period ? '_'.$this->sanitizeFilenameSegment($period) : '').'.xlsx';

            return Excel::download(
                new DistributionStudentAuditReport($period, $studyProgramId, $generationId, $search, $pickupStatus),
                $filename
            );
        }

        $reportService = app(ReportService::class);
        $data = $reportService->getDistributionRecap($period, $studyProgramId, $generationId);
        $allStudentDetails = $reportService->getStudentDistributionRecapDetails($period, $studyProgramId, $generationId, $search, $pickupStatus);
        $studentMonitoringSummary = [
            'total' => $allStudentDetails->count(),
            'completed' => $allStudentDetails->where('status_key', 'completed')->count(),
            'partial' => $allStudentDetails->where('status_key', 'partial')->count(),
            'unclaimed' => $allStudentDetails->where('status_key', 'unclaimed')->count(),
        ];
        $studentDetails = $this->paginateCollection($allStudentDetails, 50, $request, 'student_page');

        $periods = collect(app(EligibilityService::class)->availablePeriods())
            ->merge(DistributionSchedule::whereNotNull('period')->distinct()->pluck('period'))
            ->unique()
            ->sortDesc()
            ->values();
        $studyPrograms = StudyProgram::orderBy('name', 'asc')->get();
        $generations = StudentGeneration::orderByDesc('code')->get();

        return view('report.distribution-recap', compact(
            'data',
            'studentDetails',
            'studentMonitoringSummary',
            'periods',
            'studyPrograms',
            'generations',
            'period',
            'studyProgramId',
            'generationId',
            'search',
            'pickupStatus'
        ));
    }

    public function stockOutBySize(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'category' => 'nullable|string|max:30',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        return Excel::download(
            new StockOutBySizeReport(
                $validated['category'] ?? null,
                $validated['start_date'] ?? null,
                $validated['end_date'] ?? null
            ),
            'Ringkasan_Stock_Out_Per_Ukuran.xlsx'
        );
    }

    public function studentChecklist(Request $request): View|BinaryFileResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|string|max:50',
            'study_program_id' => 'nullable|integer|exists:study_programs,id',
            'generation_id' => 'nullable|integer|exists:student_generations,id',
            'export' => 'nullable|boolean',
        ]);

        $period = filled($validated['period'] ?? null) ? trim((string) $validated['period']) : null;
        $studyProgramId = ! empty($validated['study_program_id']) ? (int) $validated['study_program_id'] : null;
        $generationId = ! empty($validated['generation_id']) ? (int) $validated['generation_id'] : null;

        if ($request->boolean('export')) {
            return Excel::download(
                new StudentChecklistMatrixReport($period, $studyProgramId, $generationId),
                'Matriks_Checklist_Seragam_Mahasiswa'.($period ? '_'.$this->sanitizeFilenameSegment($period) : '').'.xlsx'
            );
        }

        $matrix = app(ReportService::class)->getStudentChecklistMatrix($period, $studyProgramId, $generationId);
        $matrix['rows'] = $this->paginateCollection($matrix['rows'], 50, $request);
        $periods = collect(app(EligibilityService::class)->availablePeriods())
            ->merge(DistributionSchedule::whereNotNull('period')->distinct()->pluck('period'))
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();
        $studyPrograms = StudyProgram::orderBy('name')->get();
        $generations = StudentGeneration::orderByDesc('code')->get();

        return view('report.student-checklist', compact(
            'matrix',
            'periods',
            'studyPrograms',
            'generations',
            'period',
            'studyProgramId',
            'generationId'
        ));
    }

    public function loss(Request $request): BinaryFileResponse
    {
        $request->validate([
            'period' => 'nullable|string',
            'category' => 'nullable|string',
        ]);

        $filename = 'Laporan_Susut_Stok.xlsx';

        return Excel::download(
            new LossReport($request->input('period'), $request->input('category')),
            $filename
        );
    }

    private function sanitizeFilenameSegment(string $value): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($value));

        return trim((string) $sanitized, '._-') ?: 'file';
    }

    private function paginateCollection(Collection $items, int $perPage, Request $request, string $pageName = 'page'): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input($pageName, 1));
        $slice = $items->forPage($page, $perPage)->values();

        return new LengthAwarePaginator(
            $slice,
            $items->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
                'query' => $request->query(),
            ]
        );
    }
}
