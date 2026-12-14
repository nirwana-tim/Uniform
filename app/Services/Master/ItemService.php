<?php

namespace App\Services\Master;

use App\Models\DistributionItem;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemDepartment;
use App\Models\ItemSize;
use App\Models\ItemType;
use App\Models\ItemVariant;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReceiveItem;
use App\Services\CacheKeyRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ItemService
{
    public function store(array $data): Item
    {
        $category = ItemCategory::findOrFail($data['category_id']);
        $type = ! empty($data['type_id']) ? ItemType::findOrFail($data['type_id']) : null;
        $department = ! empty($data['department_id']) ? ItemDepartment::findOrFail($data['department_id']) : null;
        $sizes = ItemSize::whereIn('id', $data['size_ids'])->get();

        $genderLabels = ['L' => 'Laki - Laki', 'P' => 'Perempuan', 'U' => 'Unisex'];

        $code = $category->code.'-'.$data['gender'].'-'.($type?->code ?? 'XX').'-'.($department?->code ?? '00');
        $name = $category->label.' '.($genderLabels[$data['gender']] ?? '').' '.($type?->label ?? '').' '.($department?->label ?? '');

        if (Item::where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'category_id' => "Item dengan kode {$code} sudah ada.",
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $code, $name, $sizes) {
                $item = Item::create([
                    'base_code' => $code,
                    'code' => $code,
                    'name' => trim($name),
                    'gender' => $data['gender'],
                    'category_id' => $data['category_id'],
                    'type_id' => $data['type_id'] ?? null,
                    'department_id' => $data['department_id'] ?? null,
                    'unit' => $data['unit'] ?? 'pcs',
                    'selling_price' => $data['selling_price'] ?? 0,
                    'hpp' => $data['hpp'] ?? 0,
                ]);

                $skusToCreate = $sizes->map(fn ($size) => $code.'-'.$size->code)->toArray();
                ItemVariant::whereNull('item_id')->whereIn('sku', $skusToCreate)->delete();

                $this->insertMissingVariants($item, $sizes, $code, false);

                CacheKeyRegistry::forgetReportLookup();

                return $item;
            });
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $msg = strtolower($e->getMessage());
            if (in_array($sqlState, ['23000', '23505'], true) || str_contains($msg, 'duplicate entry') || str_contains($msg, 'unique constraint')) {
                throw ValidationException::withMessages([
                    'category_id' => "Item dengan kode {$code} sudah ada. Silakan coba lagi.",
                ]);
            }
            throw $e;
        }
    }

    public function update(Item $item, array $data): Item
    {
        return DB::transaction(function () use ($item, $data) {
            $old = $item->toArray();

            $category = ItemCategory::findOrFail($data['category_id']);
            $type = ! empty($data['type_id']) ? ItemType::findOrFail($data['type_id']) : null;
            $department = ! empty($data['department_id']) ? ItemDepartment::findOrFail($data['department_id']) : null;
            $sizes = ItemSize::whereIn('id', $data['size_ids'])->get();

            $genderLabels = ['L' => 'Laki - Laki', 'P' => 'Perempuan', 'U' => 'Unisex'];

            $newCode = $category->code.'-'.$data['gender'].'-'.($type?->code ?? 'XX').'-'.($department?->code ?? '00');
            $newName = trim($category->label.' '.($genderLabels[$data['gender']] ?? '').' '.($type?->label ?? '').' '.($department?->label ?? ''));

            if ($newCode !== $item->code && Item::where('code', $newCode)->exists()) {
                throw ValidationException::withMessages([
                    'category_id' => "Item dengan kode {$newCode} sudah ada.",
                ]);
            }

            $updateData = $data;
            $updateData['code'] = $newCode;
            $updateData['base_code'] = $newCode;
            $updateData['name'] = $newName;
            unset($updateData['size_ids']);

            $item->update($updateData);

            if ($newCode !== $old['code']) {
                $item->variants()->get()->each(function (ItemVariant $variant) use ($newCode) {
                    $variant->update(['sku' => $newCode.'-'.$variant->size]);
                });
            }

            $skusToCreate = $sizes->map(fn ($size) => $newCode.'-'.$size->code)->toArray();
            ItemVariant::whereNull('item_id')->whereIn('sku', $skusToCreate)->delete();

            $this->insertMissingVariants($item, $sizes, $newCode);

            CacheKeyRegistry::forgetReportLookup();

            return $item;
        });
    }

    private function insertMissingVariants(Item $item, Collection $sizes, string $code, bool $checkExisting = true): void
    {
        if ($sizes->isEmpty()) {
            return;
        }

        $existingSizeIds = $checkExisting
            ? $item->variants()
                ->whereIn('size_id', $sizes->pluck('id'))
                ->pluck('size_id')
                ->flip()
            : collect();

        $now = now();
        $rows = [];

        foreach ($sizes as $size) {
            if ($existingSizeIds->has($size->id)) {
                continue;
            }

            $rows[] = [
                'item_id' => $item->id,
                'size_id' => $size->id,
                'size' => $size->code,
                'size_label' => $size->label,
                'sku' => $code.'-'.$size->code,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            ItemVariant::insert($rows);
        }
    }

    public function destroy(Item $item): void
    {
        $hasHistory = StockMovement::where('item_id', $item->id)->exists()
            || DistributionItem::where('item_id', $item->id)->exists()
            || StockReceiveItem::where('item_id', $item->id)->exists()
            || StockBalance::where('item_id', $item->id)->where('quantity', '>', 0)->exists();

        if ($hasHistory) {
            throw new \RuntimeException(
                "Item \"{$item->name}\" tidak dapat dihapus karena memiliki riwayat stok atau transaksi. Silakan nonaktifkan status item."
            );
        }

        DB::transaction(function () use ($item) {
            $item->variants()->delete();
            $item->delete();
        });

        CacheKeyRegistry::forgetReportLookup();
    }
}
