<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Models\StockOpname;
use App\Services\Finance\EligibilityService;
use App\Services\ImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class ImportController extends Controller
{
    public function __construct(
        protected ImportService $importService
    ) {}

    public function index(): View
    {
        return view('import.index');
    }

    public function result(ImportBatch $importBatch): View
    {
        $user = auth()->user();

        abort_unless(
            $user && ($user->hasRole('super_admin') || (int) $importBatch->imported_by === (int) $user->id),
            403
        );

        return view('import.result', [
            'batch' => $importBatch,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = [
            'import_type' => ['required', 'string', 'in:student,eligibility,item,stock_opname,item_price,entitlement,stock_receive'],
            'stock_opname_id' => ['nullable', 'integer', 'exists:stock_opnames,id'],
            'reference_number' => [
                'nullable',
                Rule::when(
                    $request->input('import_type') === 'stock_opname' && ! $request->filled('stock_opname_id'),
                    ['required', 'string', 'max:100', 'unique:stock_opnames,reference_number']
                ),
            ],
            'opname_date' => ['nullable', 'date'],
            'period' => ['nullable', 'string', 'max:255'],
            'file_path' => ['nullable', 'string', 'max:500'],
        ];

        $hasPreuploadedFile = $request->has('file_path') && $request->filled('file_path');
        if (! $hasPreuploadedFile) {
            $rules['file'] = ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'reference_number.required' => 'Reference No. wajib diisi jika tidak memilih batch Stock Opname yang sudah ada.',
            'reference_number.unique' => 'Reference No. Stock Opname sudah digunakan.',
        ]);

        if ($validator->fails()) {
            $importType = (string) $request->input('import_type', '');
            $fallbackRoute = $importType === 'stock_opname'
                ? route('inventory.stock-opname.index')
                : route('import.index');

            return redirect($fallbackRoute)
                ->withErrors($validator)
                ->with('error', $validator->errors()->first());
        }

        $validated = $validator->validated();

        if ($hasPreuploadedFile) {
            $filePath = $validated['file_path'];

            if (! str_starts_with($filePath, 'imports/') || str_contains($filePath, '..') || str_contains($filePath, '\\')) {
                return redirect()->route('import.index')->with('error', 'Invalid file path.');
            }

            if (! Storage::disk('local')->exists($filePath)) {
                return redirect()->route('import.index')->with('error', 'File not found. Please upload again.');
            }
        } else {
            $file = $request->file('file');
            $fileName = time().'_'.preg_replace('/[^a-zA-Z0-9._-]/', '', $file->getClientOriginalName());
            $filePath = $file->storeAs('imports', $fileName, 'local');
        }

        $fallbackRoute = $validated['import_type'] === 'stock_opname'
            ? route('inventory.stock-opname.index')
            : route('import.index');

        try {
            $batch = $this->importService->processImport(
                $validated['import_type'],
                Storage::disk('local')->path($filePath),
                $request->user()->id,
                $request->integer('stock_opname_id') ?: null,
                $validated['reference_number'] ?? null,
                $validated['opname_date'] ?? null,
                $validated['period'] ?? null,
            );
        } catch (\Throwable $e) {
            return redirect($fallbackRoute)
                ->with('error', 'Import gagal diproses: '.$e->getMessage());
        } finally {
            // Clean up temporary import file after processing even when processImport fails
            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }
        }

        if ($batch->status === 'completed') {
            return redirect()
                ->route('import.result', $batch)
                ->with('success', "Import berhasil. {$batch->success_rows} dari {$batch->total_rows} baris diproses.");
        }

        return redirect()
            ->route('import.result', $batch)
            ->with('error', 'Import gagal. Lihat log untuk detail.');
    }

    public function preview(Request $request): View
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'import_type' => ['required', 'string', 'in:student,eligibility,item,stock_opname,item_price,entitlement,stock_receive'],
        ]);

        $file = $request->file('file');
        abort_if($file === null, 422, 'Berkas import tidak terbaca.');

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '', $file->getClientOriginalName()) ?? '';
        $fileName = time().'_'.$safeName;
        $this->pruneStaleImportFiles();
        $filePath = $file->storeAs('imports', $fileName, 'local');

        if ($filePath === false) {
            throw ValidationException::withMessages([
                'file' => 'Gagal menyimpan berkas import ke storage.',
            ]);
        }

        $previewImporter = in_array($validated['import_type'], ['student', 'eligibility'], true)
            ? new class extends StringValueBinder implements ToCollection, WithCustomValueBinder
            {
                public function collection(Collection $collection): void {}
            }
        : null;

        $data = Excel::toCollection(
            $previewImporter,
            Storage::disk('local')->path($filePath)
        )->first() ?? collect();

        $headingRow = $this->headingRowFor($validated['import_type']);
        $headers = $data->isNotEmpty() && $data->has($headingRow - 1)
            ? $data->get($headingRow - 1)->values()->map(fn ($value) => (string) $value)->all()
            : [];
        $rawRows = $data->isNotEmpty() ? $data->skip($headingRow)->values() : collect();
        $rows = $rawRows->map(function ($row) use ($headers) {
            $values = $row instanceof Collection ? $row->values()->all() : array_values((array) $row);

            $keyed = [];
            foreach ($headers as $index => $header) {
                $keyed[$header] = $values[$index] ?? null;
            }

            return $keyed;
        });
        $totalDataRows = $rows->count();

        $draftBatches = $validated['import_type'] === 'stock_opname'
            ? StockOpname::where('status', 'draft')->latest()->get(['id', 'reference_number', 'period', 'opname_date'])
            : collect();
        $defaultPeriod = $validated['import_type'] === 'stock_opname'
            ? app(EligibilityService::class)->resolveWritePeriod()
            : '';

        return view('import.preview', [
            'headers' => $headers,
            'rows' => $rows,
            'importType' => $validated['import_type'],
            'filePath' => $filePath,
            'totalDataRows' => $totalDataRows,
            'draftBatches' => $draftBatches,
            'defaultPeriod' => $defaultPeriod,
        ]);
    }

    private function headingRowFor(string $importType): int
    {
        return $importType === 'student' ? 1 : 4;
    }

    private function pruneStaleImportFiles(int $hours = 2): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subHours($hours)->getTimestamp();

        foreach ($disk->files('imports') as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
