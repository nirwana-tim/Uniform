<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GpmService
{
    /**
     * Calculate Gross Profit Margin ratio (0..1 scale for Excel percentage format).
     *
     * Formula: 1 - (Harga Inventory out (HPP) / Harga Penjualan Bersih)
     */
    public static function calculateGpmRatio(float $totalHpp, float $totalNetSales): float
    {
        if ($totalNetSales <= 0.0) {
            return 0.0;
        }

        return 1.0 - ($totalHpp / $totalNetSales);
    }

    /**
     * Calculate Gross Profit Margin percentage (0..100 scale, rounded to 2 decimals).
     *
     * Formula: 100% - (Harga Inventory out (HPP) / Harga Penjualan Bersih)
     */
    public static function calculateGpmPercentage(float $totalHpp, float $totalNetSales): float
    {
        return round(self::calculateGpmRatio($totalHpp, $totalNetSales) * 100, 2);
    }

    /**
     * @return Collection<int, array{
     *     item_id: int,
     *     item_code: string,
     *     item_name: string,
     *     category_name: string,
     *     qty_sold: int,
     *     hpp: float,
     *     selling_price: float,
     *     total_hpp: float,
     *     total_selling_price: float,
     *     laba_rugi: float,
     *     gpm_ratio: float,
     *     gpm_percentage: float
     * }>
     */
    public function calculateGpm(
        ?string $period = null,
        ?string $category = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $itemId = null
    ): Collection {
        $period = $period !== null ? trim($period) : null;
        $category = $category !== null ? trim($category) : null;
        $startDate = $startDate !== null ? trim($startDate) : null;
        $endDate = $endDate !== null ? trim($endDate) : null;

        $query = DB::table('distribution_items')
            ->join('distribution_transactions', 'distribution_items.transaction_id', '=', 'distribution_transactions.id')
            ->join('items', 'distribution_items.item_id', '=', 'items.id')
            ->leftJoin('item_categories', 'items.category_id', '=', 'item_categories.id')
            ->select(
                'distribution_items.item_id',
                'items.code as item_code',
                'items.name as item_name_raw',
                'item_categories.code as category_code',
                'item_categories.label as category_name',
                DB::raw('SUM(distribution_items.quantity) as qty_sold'),
                DB::raw('SUM(distribution_items.quantity * distribution_items.hpp) as total_hpp'),
                DB::raw('SUM(distribution_items.quantity * distribution_items.selling_price_at_distribution) as total_selling_price')
            )
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->where('distribution_items.quantity', '>', 0)
            ->groupBy(
                'distribution_items.item_id',
                'items.code',
                'items.name',
                'item_categories.code',
                'item_categories.label'
            )
            ->orderBy('item_categories.code')
            ->orderBy('items.name');

        if ($period !== null && $period !== '') {
            $query->leftJoin('distribution_schedules', 'distribution_transactions.schedule_id', '=', 'distribution_schedules.id')
                ->whereRaw('COALESCE(distribution_transactions.period, distribution_schedules.period) = ?', [$period]);
        }

        if ($category !== null && $category !== '') {
            $query->where('item_categories.code', $category);
        }

        if ($itemId !== null && $itemId > 0) {
            $query->where('distribution_items.item_id', $itemId);
        }

        if ($startDate !== null && $startDate !== '') {
            $query->where(function ($q) use ($startDate) {
                $q->where('distribution_transactions.pickup_time', '>=', $startDate.' 00:00:00')
                    ->orWhere(function ($sub) use ($startDate) {
                        $sub->whereNull('distribution_transactions.pickup_time')
                            ->where('distribution_transactions.created_at', '>=', $startDate.' 00:00:00');
                    });
            });
        }

        if ($endDate !== null && $endDate !== '') {
            $query->where(function ($q) use ($endDate) {
                $q->where('distribution_transactions.pickup_time', '<=', $endDate.' 23:59:59')
                    ->orWhere(function ($sub) use ($endDate) {
                        $sub->whereNull('distribution_transactions.pickup_time')
                            ->where('distribution_transactions.created_at', '<=', $endDate.' 23:59:59');
                    });
            });
        }

        $distRows = $query->get();

        // Poin 14: Consolidate Retail POS sales (only when not filtering by a student distribution schedule period).
        $mergedByItem = [];

        foreach ($distRows as $row) {
            $id = (int) $row->item_id;
            $mergedByItem[$id] = [
                'item_id' => $id,
                'item_code' => (string) ($row->item_code ?? ''),
                'item_name' => (string) ($row->item_name_raw ?? '-'),
                'category_code' => (string) ($row->category_code ?? ''),
                'category_name' => (string) ($row->category_name ?? '-'),
                'qty_sold' => (int) $row->qty_sold,
                'total_hpp' => (float) $row->total_hpp,
                'total_selling_price' => (float) $row->total_selling_price,
            ];
        }

        if ($period === null || $period === '') {
            $retailQuery = DB::table('retail_sale_items')
                ->join('retail_sales', 'retail_sale_items.retail_sale_id', '=', 'retail_sales.id')
                ->join('items', 'retail_sale_items.item_id', '=', 'items.id')
                ->leftJoin('item_categories', 'items.category_id', '=', 'item_categories.id')
                ->select(
                    'retail_sale_items.item_id',
                    'items.code as item_code',
                    'items.name as item_name_raw',
                    'item_categories.code as category_code',
                    'item_categories.label as category_name',
                    DB::raw('SUM(retail_sale_items.quantity) as qty_sold'),
                    DB::raw('SUM(retail_sale_items.line_hpp) as total_hpp'),
                    DB::raw('SUM(retail_sale_items.line_total) as total_selling_price')
                )
                ->where('retail_sales.status', 'completed')
                ->whereNull('retail_sales.deleted_at')
                ->where('retail_sale_items.quantity', '>', 0)
                ->groupBy(
                    'retail_sale_items.item_id',
                    'items.code',
                    'items.name',
                    'item_categories.code',
                    'item_categories.label'
                );

            if ($category !== null && $category !== '') {
                $retailQuery->where('item_categories.code', $category);
            }

            if ($itemId !== null && $itemId > 0) {
                $retailQuery->where('retail_sale_items.item_id', $itemId);
            }

            if ($startDate !== null && $startDate !== '') {
                $retailQuery->where('retail_sales.sold_at', '>=', $startDate.' 00:00:00');
            }

            if ($endDate !== null && $endDate !== '') {
                $retailQuery->where('retail_sales.sold_at', '<=', $endDate.' 23:59:59');
            }

            foreach ($retailQuery->get() as $row) {
                $id = (int) $row->item_id;
                if (! isset($mergedByItem[$id])) {
                    $mergedByItem[$id] = [
                        'item_id' => $id,
                        'item_code' => (string) ($row->item_code ?? ''),
                        'item_name' => (string) ($row->item_name_raw ?? '-'),
                        'category_code' => (string) ($row->category_code ?? ''),
                        'category_name' => (string) ($row->category_name ?? '-'),
                        'qty_sold' => 0,
                        'total_hpp' => 0.0,
                        'total_selling_price' => 0.0,
                    ];
                }
                $mergedByItem[$id]['qty_sold'] += (int) $row->qty_sold;
                $mergedByItem[$id]['total_hpp'] += (float) $row->total_hpp;
                $mergedByItem[$id]['total_selling_price'] += (float) $row->total_selling_price;
            }
        }

        usort($mergedByItem, fn (array $a, array $b): int => [$a['category_code'], $a['item_name']] <=> [$b['category_code'], $b['item_name']]);

        return collect($mergedByItem)->map(function (array $row): array {
            $qtySold = (int) $row['qty_sold'];
            $totalHpp = round((float) $row['total_hpp'], 2);
            $totalSelling = round((float) $row['total_selling_price'], 2);
            $labaRugi = round($totalSelling - $totalHpp, 2);
            $avgHpp = $qtySold > 0 ? round($totalHpp / $qtySold, 2) : 0.0;
            $avgSellingPrice = $qtySold > 0 ? round($totalSelling / $qtySold, 2) : 0.0;
            $gpmRatio = self::calculateGpmRatio($totalHpp, $totalSelling);

            return [
                'item_id' => $row['item_id'],
                'item_code' => $row['item_code'],
                'item_name' => $row['item_name'],
                'category_name' => $row['category_name'],
                'qty_sold' => $qtySold,
                'hpp' => $avgHpp,
                'selling_price' => $avgSellingPrice,
                'total_hpp' => $totalHpp,
                'total_selling_price' => $totalSelling,
                'laba_rugi' => $labaRugi,
                'gpm_ratio' => $gpmRatio,
                'gpm_percentage' => round($gpmRatio * 100, 2),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>|null  $gpmData
     * @return Collection<int, array{
     *     category: string,
     *     total_qty: int,
     *     total_hpp: float,
     *     total_selling_price: float,
     *     laba_rugi: float,
     *     gpm_ratio: float,
     *     gpm_percentage: float
     * }>
     */
    public function getGpmByCategory(
        ?string $period = null,
        ?Collection $gpmData = null,
        ?string $category = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $itemId = null
    ): Collection {
        $gpmData ??= $this->calculateGpm($period, $category, $startDate, $endDate, $itemId);

        return $gpmData->groupBy('category_name')->map(function (Collection $items, string $category): array {
            $totalQty = (int) $items->sum('qty_sold');
            $totalHpp = round((float) $items->sum('total_hpp'), 2);
            $totalSelling = round((float) $items->sum('total_selling_price'), 2);
            $labaRugi = round($totalSelling - $totalHpp, 2);
            $gpmRatio = self::calculateGpmRatio($totalHpp, $totalSelling);

            return [
                'category' => $category,
                'total_qty' => $totalQty,
                'total_hpp' => $totalHpp,
                'total_selling_price' => $totalSelling,
                'laba_rugi' => $labaRugi,
                'gpm_ratio' => $gpmRatio,
                'gpm_percentage' => round($gpmRatio * 100, 2),
            ];
        })->values();
    }

    /**
     * @return Collection<int, array{
     *     period: string,
     *     qty_sold: int,
     *     total_hpp: float,
     *     total_selling_price: float,
     *     laba_rugi: float,
     *     gpm_ratio: float,
     *     gpm_percentage: float
     * }>
     */
    public function getGpmByPeriod(): Collection
    {
        $periodExpr = 'COALESCE(distribution_transactions.period, distribution_schedules.period)';

        $results = DB::table('distribution_items')
            ->join('distribution_transactions', 'distribution_items.transaction_id', '=', 'distribution_transactions.id')
            ->leftJoin('distribution_schedules', 'distribution_transactions.schedule_id', '=', 'distribution_schedules.id')
            ->join('items', 'distribution_items.item_id', '=', 'items.id')
            ->select(
                DB::raw("{$periodExpr} as period"),
                DB::raw('SUM(distribution_items.quantity) as qty_sold'),
                DB::raw('SUM(distribution_items.quantity * distribution_items.hpp) as total_hpp'),
                DB::raw('SUM(distribution_items.quantity * distribution_items.selling_price_at_distribution) as total_selling_price')
            )
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->where('distribution_items.quantity', '>', 0)
            ->whereRaw("{$periodExpr} IS NOT NULL")
            ->groupBy(DB::raw($periodExpr))
            ->orderBy(DB::raw($periodExpr))
            ->get();

        $mapped = $results->map(function (object $row): array {
            $totalHpp = round((float) $row->total_hpp, 2);
            $totalSelling = round((float) $row->total_selling_price, 2);
            $labaRugi = round($totalSelling - $totalHpp, 2);
            $gpmRatio = self::calculateGpmRatio($totalHpp, $totalSelling);

            return [
                'period' => (string) $row->period,
                'qty_sold' => (int) $row->qty_sold,
                'total_hpp' => $totalHpp,
                'total_selling_price' => $totalSelling,
                'laba_rugi' => $labaRugi,
                'gpm_ratio' => $gpmRatio,
                'gpm_percentage' => round($gpmRatio * 100, 2),
            ];
        });

        $retail = DB::table('retail_sale_items')
            ->join('retail_sales', 'retail_sale_items.retail_sale_id', '=', 'retail_sales.id')
            ->where('retail_sales.status', 'completed')
            ->whereNull('retail_sales.deleted_at')
            ->where('retail_sale_items.quantity', '>', 0)
            ->selectRaw('SUM(retail_sale_items.quantity) as qty_sold, SUM(retail_sale_items.line_hpp) as total_hpp, SUM(retail_sale_items.line_total) as total_selling_price')
            ->first();

        if ($retail && (int) ($retail->qty_sold ?? 0) > 0) {
            $totalHpp = round((float) $retail->total_hpp, 2);
            $totalSelling = round((float) $retail->total_selling_price, 2);
            $labaRugi = round($totalSelling - $totalHpp, 2);
            $gpmRatio = self::calculateGpmRatio($totalHpp, $totalSelling);

            $mapped->push([
                'period' => 'Penjualan Eceran (POS)',
                'qty_sold' => (int) $retail->qty_sold,
                'total_hpp' => $totalHpp,
                'total_selling_price' => $totalSelling,
                'laba_rugi' => $labaRugi,
                'gpm_ratio' => $gpmRatio,
                'gpm_percentage' => round($gpmRatio * 100, 2),
            ]);
        }

        return $mapped;
    }
}
