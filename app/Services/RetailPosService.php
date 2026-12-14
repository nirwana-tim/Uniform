<?php

namespace App\Services;

use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\RetailSale;
use App\Models\RetailSaleItem;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Master\ItemPriceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RetailPosService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly ItemPriceService $itemPriceService,
    ) {}

    /**
     * Search sellable item variants with real-time stock and locked active selling price.
     *
     * @return Collection<int, array{
     *     item_id: int,
     *     variant_id: int,
     *     item_name: string,
     *     item_code: string,
     *     sku: string,
     *     size_label: string,
     *     stock: int,
     *     selling_price: float
     * }>
     */
    public function searchSellableVariants(?string $query = null, int $limit = 30): Collection
    {
        $escaped = filled($query) ? str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $query)) : null;

        $variants = ItemVariant::query()
            ->with(['item.category'])
            ->whereHas('item', fn ($q) => $q->where('is_active', true))
            ->when($escaped, function ($q) use ($escaped) {
                $q->where(function ($sub) use ($escaped) {
                    $sub->where('sku', 'like', "%{$escaped}%")
                        ->orWhere('size_label', 'like', "%{$escaped}%")
                        ->orWhereRelation('item', 'name', 'like', "%{$escaped}%")
                        ->orWhereRelation('item', 'code', 'like', "%{$escaped}%");
                });
            })
            ->orderBy('sku')
            ->limit($limit)
            ->get();

        if ($variants->isEmpty()) {
            return collect();
        }

        $itemIds = $variants->pluck('item_id')->unique()->values()->all();
        $variantIds = $variants->pluck('id')->all();

        $balances = StockBalance::whereIn('item_id', $itemIds)
            ->whereIn('variant_id', $variantIds)
            ->get()
            ->keyBy(fn (StockBalance $b) => $b->item_id.'-'.$b->variant_id);

        $priceCache = $this->itemPriceService->resolveActiveSellingPrices($itemIds, now());

        return $variants->map(function (ItemVariant $variant) use ($balances, $priceCache): array {
            $item = $variant->item;
            $stock = (int) ($balances->get($variant->item_id.'-'.$variant->id)?->quantity ?? 0);

            return [
                'item_id' => (int) $variant->item_id,
                'variant_id' => (int) $variant->id,
                'item_name' => (string) ($item?->name ?? '-'),
                'item_code' => (string) ($item?->code ?? '-'),
                'sku' => (string) ($variant->sku ?? $item?->code ?? '-'),
                'size_label' => (string) ($variant->size_label ?: $variant->size ?: '-'),
                'stock' => $stock,
                'selling_price' => (float) ($priceCache[$variant->item_id] ?? $item?->selling_price ?? 0),
            ];
        })->values();
    }

    /**
     * Process a standalone retail POS checkout (Poin 14):
     * - Locks selling price from master ItemPrice (cashier cannot tamper).
     * - Deducts physical warehouse stock via FIFO batch.
     * - Freezes FIFO HPP per line item and calculates gross profit.
     *
     * @param  array{
     *     customer_name?: ?string,
     *     payment_method: string,
     *     paid_amount?: float|int|null,
     *     notes?: ?string,
     *     items: array<int, array{item_id: int, variant_id: int, quantity: int}>
     * }  $data
     */
    public function checkout(array $data, User $cashier): RetailSale
    {
        return DB::transaction(function () use ($data, $cashier) {
            $requestedItems = $data['items'];
            $itemIds = array_values(array_unique(array_column($requestedItems, 'item_id')));
            $variantIds = array_values(array_unique(array_column($requestedItems, 'variant_id')));

            $items = Item::whereIn('id', $itemIds)->get()->keyBy('id');
            $variants = ItemVariant::whereIn('id', $variantIds)->get()->keyBy('id');

            $balances = StockBalance::whereIn('item_id', $itemIds)
                ->whereIn('variant_id', $variantIds)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (StockBalance $b) => $b->item_id.'-'.$b->variant_id);

            $priceCache = $this->itemPriceService->resolveActiveSellingPrices($itemIds, now());
            $requestedByVariant = [];
            $linePayloads = [];
            $fifoRequests = [];
            $subtotal = 0.0;

            foreach ($requestedItems as $idx => $row) {
                $itemId = (int) $row['item_id'];
                $variantId = (int) $row['variant_id'];
                $qty = (int) $row['quantity'];

                $item = $items->get($itemId);
                $variant = $variants->get($variantId);

                if (! $item || ! $variant || (int) $variant->item_id !== $item->id) {
                    throw new \RuntimeException('Barang atau varian ukuran tidak valid.');
                }

                if (! $item->is_active) {
                    throw new \RuntimeException("Barang {$item->name} sedang nonaktif dan tidak dapat dijual.");
                }

                if ($qty <= 0) {
                    throw new \RuntimeException('Jumlah item penjualan minimal 1.');
                }

                $pairKey = $item->id.'-'.$variant->id;
                $requestedByVariant[$pairKey] = ($requestedByVariant[$pairKey] ?? 0) + $qty;
                $available = (int) ($balances->get($pairKey)?->quantity ?? 0);
                if ($available < $requestedByVariant[$pairKey]) {
                    throw new \RuntimeException(
                        "Stok {$item->name} ({$variant->size_label}) tidak mencukupi (tersedia {$available}, diminta {$requestedByVariant[$pairKey]})."
                    );
                }

                // Always lock selling price from active ItemPrice (Poin 14)
                $sellingPrice = (float) ($priceCache[$item->id] ?? $item->selling_price ?? 0);
                $lineTotal = round($sellingPrice * $qty, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $linePayloads[$idx] = [
                    'item_id' => $item->id,
                    'variant_id' => $variant->id,
                    'item_name_snapshot' => $item->name,
                    'sku_snapshot' => $variant->sku ?? $item->code,
                    'size_snapshot' => $variant->size_label ?: $variant->size,
                    'quantity' => $qty,
                    'selling_price' => $sellingPrice,
                    'hpp' => 0.0,
                    'line_total' => $lineTotal,
                    'line_hpp' => 0.0,
                ];

                $fifoRequests[$idx] = [
                    'item_id' => $item->id,
                    'variant_id' => $variant->id,
                    'quantity' => $qty,
                ];
            }

            $paymentMethod = (string) $data['payment_method'];
            $paidAmount = $paymentMethod === 'cash'
                ? round((float) ($data['paid_amount'] ?? $subtotal), 2)
                : $subtotal;

            if ($paymentMethod === 'cash' && $paidAmount < $subtotal) {
                throw new \RuntimeException('Nominal uang diterima kurang dari total belanja.');
            }

            $changeAmount = $paymentMethod === 'cash'
                ? round(max(0.0, $paidAmount - $subtotal), 2)
                : 0.0;

            $periodKey = now()->format('Ym');
            $seq = $this->stockService->nextSequence('POS', $periodKey);
            $invoiceNumber = 'POS-'.$periodKey.'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $sale = RetailSale::create([
                'invoice_number' => $invoiceNumber,
                'cashier_id' => $cashier->id,
                'customer_name' => filled($data['customer_name'] ?? null) ? trim((string) $data['customer_name']) : 'Umum',
                'payment_method' => $paymentMethod,
                'subtotal' => $subtotal,
                'total_amount' => $subtotal,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'total_hpp' => 0,
                'status' => 'completed',
                'sold_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $fifoResults = $this->stockService->deductStockFifos(
                array_values($fifoRequests),
                RetailSale::class,
                $sale->id,
                "Penjualan Eceran POS: {$invoiceNumber}",
                $balances,
                true
            );

            $totalHpp = 0.0;
            $now = now();
            $insertRows = [];

            foreach (array_keys($fifoRequests) as $position => $idx) {
                $blendedHpp = (float) $fifoResults[$position]['blended_hpp'];
                $lineHpp = round((float) $fifoResults[$position]['total_cost'], 2);
                $totalHpp = round($totalHpp + $lineHpp, 2);

                $linePayloads[$idx]['retail_sale_id'] = $sale->id;
                $linePayloads[$idx]['hpp'] = $blendedHpp;
                $linePayloads[$idx]['line_hpp'] = $lineHpp;
                $linePayloads[$idx]['created_at'] = $now;
                $linePayloads[$idx]['updated_at'] = $now;
                $insertRows[] = $linePayloads[$idx];
            }

            RetailSaleItem::insert($insertRows);
            $sale->update(['total_hpp' => $totalHpp]);

            return $sale->fresh(['items.item', 'items.variant', 'cashier']);
        }, attempts: 5);
    }
}
