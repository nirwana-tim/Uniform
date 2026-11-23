<?php

namespace App\Services\Master;

use App\Models\DistributionItem;
use App\Models\Item;
use App\Models\ItemSize;
use App\Models\ItemVariant;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReceiveItem;

class ItemVariantService
{
    public function store(Item $item, array $data): ItemVariant
    {
        if (empty($data['sku'])) {
            $baseCode = $item->base_code;
            if (empty($baseCode)) {
                $parts = explode('-', $item->code);
                array_pop($parts);
                $baseCode = implode('-', $parts);
            }
            $data['sku'] = $baseCode.'-'.$data['size'];
        }

        if (empty($data['size_label'])) {
            $itemSize = ItemSize::find($data['size_id']);
            if ($itemSize) {
                $data['size_label'] = $itemSize->label;
            }
        }

        $variant = $item->variants()->create($data);

        return $variant;
    }

    public function destroy(Item $item, ItemVariant $variant): void
    {
        abort_if($variant->item_id !== $item->id, 404);

        $hasHistory = StockMovement::where('variant_id', $variant->id)->exists()
            || DistributionItem::where('variant_id', $variant->id)->exists()
            || StockReceiveItem::where('variant_id', $variant->id)->exists()
            || StockBalance::where('variant_id', $variant->id)->where('quantity', '>', 0)->exists();

        if ($hasHistory) {
            throw new \RuntimeException(
                "Varian ukuran \"{$variant->size}\" tidak dapat dihapus karena memiliki riwayat stok atau transaksi."
            );
        }

        $variant->delete();
    }
}
