<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStockOpnameReferenceRequest;
use App\Models\ItemCategory;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\StockOpnameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;

class StockOpnameController extends Controller
{
    public function __construct(
        private StockOpnameService $service
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $batches = StockOpname::with('creator')
            ->when($request->input('q'), function ($query, $search) {
                $search = $this->escapeLike($search);
                $query->where(function ($sub) use ($search) {
                    $sub->where('reference_number', 'like', "%{$search}%")
                        ->orWhere('period', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(20);

        if ($request->ajax()) {
            $html = view('inventory.stock-opname._table', compact('batches'))->render();
            $pagination = view('components.alpine-pagination', ['paginator' => $batches])->render();

            return response()->json(compact('html', 'pagination'));
        }

        $opnamePeriods = StockOpname::query()
            ->where('status', 'approved')
            ->whereNotNull('period')
            ->distinct()
            ->orderByDesc('period')
            ->pluck('period');
        $categories = ItemCategory::orderBy('code')->get(['code', 'label']);

        return view('inventory.stock-opname.index', compact('batches', 'opnamePeriods', 'categories'));
    }

    public function create(): View
    {
        return view('inventory.stock-opname.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reference_number' => 'required|string|max:100|unique:stock_opnames,reference_number',
            'opname_date' => 'required|date',
            'period' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $batch = $this->service->createBatch($validated);

        return redirect()->route('inventory.stock-opname.show', $batch)
            ->with('success', 'Batch stock opname berhasil dibuat.');
    }

    public function show(StockOpname $stockOpname): View
    {
        $stockOpname->load(['items.item', 'items.variant', 'creator', 'adjustments.approver']);

        return view('inventory.stock-opname.show', ['batch' => $stockOpname]);
    }

    public function updateReference(UpdateStockOpnameReferenceRequest $request, StockOpname $stockOpname): RedirectResponse
    {
        try {
            $this->service->updateReferenceNumber($stockOpname, $request->validated('reference_number'));
        } catch (\RuntimeException $e) {
            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', $e->getMessage());
        }

        return redirect()->route('inventory.stock-opname.show', $stockOpname)
            ->with('success', 'Reference No. stock opname berhasil diperbarui.');
    }

    public function upload(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        if ($stockOpname->status === 'approved') {
            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', 'Batch stock opname sudah di-approve. Tidak dapat upload ulang.');
        }

        $request->validate([
            'opname_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $file = $request->file('opname_file');
        abort_if($file === null, 422, 'Berkas opname tidak terbaca.');

        try {
            $imported = $this->service->uploadImport($stockOpname, $file);
        } catch (ExcelValidationException|IlluminateValidationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', 'Gagal memproses file stock opname. Periksa format dan isi file.');
        }

        return redirect()->route('inventory.stock-opname.show', $stockOpname)
            ->with('success', 'Data stock opname berhasil diupload.')
            ->with('total_imported', $imported);
    }

    public function approve(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        $approver = $request->user();
        abort_unless($approver instanceof User, 403);

        try {
            $this->service->createAdjustments($stockOpname, $approver);
        } catch (\DomainException|\RuntimeException $e) {
            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', $e->getMessage());
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'Stock opname') || str_contains($e->getMessage(), 'Stok tidak mencukupi') || str_contains($e->getMessage(), 'Saldo batch')) {
                return redirect()->route('inventory.stock-opname.show', $stockOpname)
                    ->with('error', $e->getMessage());
            }

            report($e);

            return redirect()->route('inventory.stock-opname.show', $stockOpname)
                ->with('error', 'Terjadi kesalahan saat menyetujui stock opname.');
        }

        return redirect()->route('inventory.stock-opname.show', $stockOpname)
            ->with('success', 'Stock opname berhasil disetujui dan adjustment telah dibuat.');
    }
}
