<?php

namespace App\Services;

use App\Imports\EligibilityImport;
use App\Imports\EntitlementImport;
use App\Imports\ItemImport;
use App\Imports\ItemPriceImport;
use App\Imports\StockOpnameImport;
use App\Imports\StockReceiveImport;
use App\Imports\StudentImport;
use App\Models\ImportBatch;
use App\Models\StockOpname;
use App\Services\Finance\EligibilityService;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class ImportService
{
    public function processImport(
        string $type,
        string $filePath,
        int $userId,
        ?int $stockOpnameId = null,
        ?string $referenceNumber = null,
        ?string $opnameDate = null,
        ?string $period = null
    ): ImportBatch {
        $batch = null;
        $totalRows = 0;

        try {
            $batch = ImportBatch::create([
                'import_type' => $type,
                'file_name' => basename($filePath),
                'total_rows' => 0,
                'success_rows' => 0,
                'failed_rows' => 0,
                'status' => 'processing',
                'imported_by' => $userId,
            ]);

            $importer = $this->resolveImporter($type, $filePath, $stockOpnameId, $userId, $referenceNumber, $opnameDate, $period);

            Excel::import($importer, $filePath);

            $totalRows = (isset($importer) && method_exists($importer, 'getTotalRows')) ? $importer->getTotalRows() : 0;
            $successRows = (isset($importer) && method_exists($importer, 'getImportedCount'))
                ? $importer->getImportedCount()
                : $totalRows;

            $batch->update([
                'status' => 'completed',
                'total_rows' => $totalRows,
                'success_rows' => $successRows,
            ]);

            $batch->refresh();

            return $batch;
        } catch (ValidationException $e) {
            if (! $batch instanceof ImportBatch) {
                throw $e;
            }

            $failures = $e->failures();
            $errorLog = collect($failures)->map(fn ($f) => [
                'row' => $f->row(),
                'attribute' => $f->attribute(),
                'errors' => $f->errors(),
            ])->toArray();

            $batch->update([
                'status' => 'failed',
                'total_rows' => (isset($importer) && method_exists($importer, 'getTotalRows')) && $importer->getTotalRows() > 0
                    ? $importer->getTotalRows()
                    : $totalRows,
                'failed_rows' => collect($failures)->pluck('row')->unique()->count(),
                'success_rows' => 0,
                'error_log' => $errorLog,
            ]);

            Log::error("Import {$type} failed", ['batch_id' => $batch->id, 'errors' => $errorLog]);

            $batch->refresh();

            return $batch;
        } catch (\Exception $e) {
            if ($batch) {
                $batch->update([
                    'status' => 'failed',
                    'error_log' => ['message' => $e->getMessage()],
                ]);
            }

            Log::error("Import {$type} exception", ['exception' => $e->getMessage()]);

            throw $e;
        }
    }

    protected function resolveImporter(
        string $type,
        string $filePath,
        ?int $stockOpnameId = null,
        ?int $userId = null,
        ?string $referenceNumber = null,
        ?string $opnameDate = null,
        ?string $period = null
    ): object {
        return match ($type) {
            'student' => new StudentImport,
            'eligibility' => new EligibilityImport,
            'item' => new ItemImport,
            'stock_opname' => $this->resolveStockOpnameImporter($stockOpnameId, $userId, $referenceNumber, $opnameDate, $period),
            'item_price' => new ItemPriceImport,
            'entitlement' => new EntitlementImport,
            'stock_receive' => new StockReceiveImport,
            default => throw new \InvalidArgumentException("Import type '{$type}' is not supported."),
        };
    }

    protected function resolveStockOpnameImporter(
        ?int $stockOpnameId,
        ?int $userId,
        ?string $referenceNumber = null,
        ?string $opnameDate = null,
        ?string $period = null
    ): StockOpnameImport {
        if ($stockOpnameId) {
            $batch = StockOpname::query()->findOrFail($stockOpnameId);
            if ($batch->status === 'approved') {
                throw new \InvalidArgumentException('Batch stock opname sudah di-approve dan tidak dapat di-import ulang.');
            }

            return new StockOpnameImport((int) $stockOpnameId);
        }

        $cleanRef = trim((string) $referenceNumber);

        if ($cleanRef === '') {
            throw new \InvalidArgumentException('Silakan pilih batch Stock Opname atau masukkan Reference No. secara manual.');
        }

        $resolvedPeriod = filled($period)
            ? trim((string) $period)
            : app(EligibilityService::class)->resolveWritePeriod();

        return new StockOpnameImport(null, [
            'reference_number' => $cleanRef,
            'opname_date' => filled($opnameDate) ? $opnameDate : now()->toDateString(),
            'period' => $resolvedPeriod,
            'notes' => 'Created from import',
            'status' => 'counted',
            'created_by' => $userId,
        ]);
    }
}
