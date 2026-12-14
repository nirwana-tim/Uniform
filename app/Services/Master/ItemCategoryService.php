<?php

namespace App\Services\Master;

use App\Models\ItemCategory;
use App\Services\CacheKeyRegistry;

class ItemCategoryService
{
    public function store(array $data): ItemCategory
    {
        $category = ItemCategory::create($data);
        CacheKeyRegistry::forgetReportLookup();

        return $category;
    }

    public function update(ItemCategory $category, array $data): ItemCategory
    {
        unset($data['code']);
        $category->update($data);
        CacheKeyRegistry::forgetReportLookup();

        return $category;
    }

    public function destroy(ItemCategory $category): void
    {
        if ($category->items()->exists()) {
            throw new \RuntimeException('Kategori barang tidak dapat dihapus karena masih digunakan pada master barang.');
        }

        $category->delete();
        CacheKeyRegistry::forgetReportLookup();
    }
}
