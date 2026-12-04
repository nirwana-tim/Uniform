<?php

use App\Models\StockBalance;
use App\Models\StockBatch;
use App\Models\StockReceiveItem;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $balances = StockBalance::query()
            ->get()
            ->keyBy(fn (StockBalance $b): string => $b->item_id.'|'.($b->variant_id ?? '0'));

        $existingBatchTotals = StockBatch::query()
            ->selectRaw('item_id, variant_id, SUM(quantity_remaining) as total_rem')
            ->groupBy('item_id', 'variant_id')
            ->get()
            ->keyBy(fn ($row): string => $row->item_id.'|'.($row->variant_id ?? '0'));

        // Allocate remaining live balance across receive items newest-first (FIFO invariant).
        $receiveItems = StockReceiveItem::with('stockReceive')
            ->orderByDesc('id')
            ->get();

        $alreadyBackfilledIds = StockBatch::query()
            ->whereNotNull('stock_receive_item_id')
            ->pluck('stock_receive_item_id')
            ->flip();

        $remainingToAllocate = [];
        foreach ($balances as $key => $balance) {
            $alreadyInBatches = (int) ($existingBatchTotals->get($key)?->total_rem ?? 0);
            $remainingToAllocate[$key] = max(0, (int) $balance->quantity - $alreadyInBatches);
        }

        foreach ($receiveItems as $item) {
            if ($alreadyBackfilledIds->has($item->id)) {
                continue;
            }

            $key = $item->item_id.'|'.($item->variant_id ?? '0');
            $allocatable = $remainingToAllocate[$key] ?? 0;

            if ($allocatable <= 0) {
                continue;
            }

            $qtyForBatch = min((int) $item->quantity, $allocatable);
            if ($qtyForBatch <= 0) {
                continue;
            }

            StockBatch::create([
                'item_id' => $item->item_id,
                'variant_id' => $item->variant_id,
                'quantity_remaining' => $qtyForBatch,
                'unit_hpp' => $item->hpp,
                'received_date' => $item->stockReceive?->receive_date ?? $item->created_at?->toDateString() ?? now()->toDateString(),
                'stock_receive_item_id' => $item->id,
            ]);

            $remainingToAllocate[$key] -= $qtyForBatch;
        }
    }

    public function down(): void
    {
        StockBatch::whereNotNull('stock_receive_item_id')
            ->whereDoesntHave('movements')
            ->delete();
    }
};
