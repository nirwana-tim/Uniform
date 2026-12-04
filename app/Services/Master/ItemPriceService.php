<?php

namespace App\Services\Master;

use App\Models\Item;
use App\Models\ItemPrice;
use Illuminate\Support\Carbon;

class ItemPriceService
{
    public function store(array $data): ItemPrice
    {
        $data['hpp'] = $data['hpp'] ?? 0;

        return ItemPrice::create($data);
    }

    public function update(ItemPrice $itemPrice, array $data): ItemPrice
    {
        unset($data['hpp']);
        $itemPrice->update($data);

        return $itemPrice;
    }

    public function destroy(ItemPrice $itemPrice): void
    {
        $itemPrice->delete();
    }

    /**
     * Resolve active selling price for an item as of a given date and optional academic year.
     * Supports Historical Price Freezing (Poin 19), Active Price at Pickup (Poin 22), and POS (Poin 14).
     */
    public function resolveActiveSellingPrice(int $itemId, ?\DateTimeInterface $asOf = null, ?string $academicYear = null): float
    {
        $asOfDate = $asOf ? Carbon::instance($asOf)->toDateString() : now()->toDateString();

        if (filled($academicYear)) {
            $byAcademicYear = ItemPrice::query()
                ->where('item_id', $itemId)
                ->where('academic_year', $academicYear)
                ->where(function ($q) use ($asOfDate) {
                    $q->whereNull('effective_date')
                        ->orWhere('effective_date', '<=', $asOfDate);
                })
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->first();

            if ($byAcademicYear) {
                return (float) $byAcademicYear->selling_price;
            }

            // Also try matching normalized academic year prefix (e.g. "2026/2027" inside "2026/2027 Ganjil")
            if (preg_match('/(\d{4}\/\d{4}|\d{2}\/\d{2})/', $academicYear, $m)) {
                $shortYear = $m[1];
                $byExtractedYear = ItemPrice::query()
                    ->where('item_id', $itemId)
                    ->where('academic_year', $shortYear)
                    ->orderByDesc('effective_date')
                    ->orderByDesc('id')
                    ->first();

                if ($byExtractedYear) {
                    return (float) $byExtractedYear->selling_price;
                }
            }
        }

        $latestEffective = ItemPrice::query()
            ->where('item_id', $itemId)
            ->where(function ($q) use ($asOfDate) {
                $q->whereNull('effective_date')
                    ->orWhere('effective_date', '<=', $asOfDate);
            })
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        if ($latestEffective) {
            return (float) $latestEffective->selling_price;
        }

        return (float) (Item::query()->whereKey($itemId)->value('selling_price') ?? 0);
    }

    /**
     * Batch-resolve active selling prices for multiple items in constant queries (eliminates N+1 in POS).
     *
     * @param  list<int>  $itemIds
     * @return array<int, float>
     */
    public function resolveActiveSellingPrices(array $itemIds, ?\DateTimeInterface $asOf = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', array_filter($itemIds))));
        if ($uniqueIds === []) {
            return [];
        }

        $asOfDate = $asOf ? Carbon::instance($asOf)->toDateString() : now()->toDateString();

        $resolved = ItemPrice::query()
            ->whereIn('item_id', $uniqueIds)
            ->where(function ($q) use ($asOfDate) {
                $q->whereNull('effective_date')
                    ->orWhere('effective_date', '<=', $asOfDate);
            })
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get(['item_id', 'selling_price'])
            ->groupBy('item_id')
            ->map(fn ($group) => (float) $group->first()->selling_price)
            ->all();

        $missingIds = array_values(array_diff($uniqueIds, array_keys($resolved)));
        if ($missingIds !== []) {
            $fallbacks = Item::query()
                ->whereIn('id', $missingIds)
                ->pluck('selling_price', 'id');

            foreach ($missingIds as $id) {
                $resolved[$id] = (float) ($fallbacks[$id] ?? 0);
            }
        }

        return $resolved;
    }

    /**
     * Ambil seluruh Tahun Akademik yang tersimpan di database (tanpa nilai hardcode).
     *
     * @return list<string>
     */
    public function academicYearOptions(): array
    {
        $existing = ItemPrice::query()
            ->whereNotNull('academic_year')
            ->where('academic_year', '!=', '')
            ->distinct()
            ->pluck('academic_year')
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '')
            ->unique()
            ->values()
            ->all();

        rsort($existing);

        return $existing;
    }
}
