<?php

namespace App\Services;

use App\Models\DistributionItem;
use App\Models\DistributionTransaction;
use App\Models\EligibilityRecord;
use App\Models\Entitlement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function getDistributionReportData(?string $period = null, ?int $studyProgramId = null): Collection
    {
        $query = DistributionTransaction::with(['student.studyProgram', 'student.generation', 'items.item', 'schedule'])
            ->whereIn('status', ['completed', 'partial']);

        if ($period) {
            $query->where(function ($q) use ($period) {
                $q->where('period', $period)
                    ->orWhere('entitlement_period', $period)
                    ->orWhereHas('schedule', function ($sq) use ($period) {
                        $sq->where('period', $period);
                    });
            });
        }

        if ($studyProgramId) {
            $query->whereHas('student', function ($q) use ($studyProgramId) {
                $q->where('study_program_id', $studyProgramId);
            });
        }

        return $query->latest()->get();
    }

    public function getDistributionSummary(?string $period = null): Collection
    {
        $query = DistributionTransaction::select(
            'students.study_program_id',
            'study_programs.name as study_program_name',
            DB::raw('COUNT(DISTINCT distribution_transactions.student_id) as total_students'),
            DB::raw('COUNT(*) as total_transactions'),
            DB::raw("SUM(CASE WHEN distribution_transactions.status = 'completed' THEN 1 ELSE 0 END) as completed"),
            DB::raw("SUM(CASE WHEN distribution_transactions.status = 'partial' THEN 1 ELSE 0 END) as partial")
        )
            ->join('students', 'distribution_transactions.student_id', '=', 'students.id')
            ->join('study_programs', 'students.study_program_id', '=', 'study_programs.id')
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->groupBy('students.study_program_id', 'study_programs.name');

        if ($period) {
            $query->where(function ($q) use ($period) {
                $q->where('distribution_transactions.period', $period)
                    ->orWhere('distribution_transactions.entitlement_period', $period)
                    ->orWhereHas('schedule', function ($sq) use ($period) {
                        $sq->where('period', $period);
                    });
            });
        }

        return $query->orderBy('study_programs.name')->get();
    }

    public function getStockReportData(?string $category = null, ?string $gender = null): Collection
    {
        return app(StockService::class)->getAllBalances($category, $gender);
    }

    public function getStockOpnameReportData(StockOpname $stockOpname): Collection
    {
        return $stockOpname->items()
            ->with(['item.category', 'variant'])
            ->join('items', 'stock_opname_items.item_id', '=', 'items.id')
            ->leftJoin('item_variants', 'stock_opname_items.variant_id', '=', 'item_variants.id')
            ->leftJoin('stock_balances', function ($join) {
                $join->on('stock_balances.item_id', '=', 'stock_opname_items.item_id')
                    ->on('stock_balances.variant_id', '=', 'stock_opname_items.variant_id');
            })
            ->select(
                'stock_opname_items.*',
                'items.name as item_name',
                'items.code as item_code',
                DB::raw('COALESCE(NULLIF(stock_balances.last_hpp, 0), items.hpp, 0) as hpp'),
                'item_variants.size as variant_size'
            )
            ->orderBy('items.name')
            ->get();
    }

    public function getGpmReportData(?string $period = null, ?int $categoryId = null): Collection
    {
        $distQuery = DistributionItem::select(
            'distribution_items.item_id',
            DB::raw('SUM(distribution_items.quantity) as qty_sold'),
            DB::raw('SUM(distribution_items.quantity * distribution_items.hpp) as total_hpp'),
            DB::raw('SUM(distribution_items.quantity * distribution_items.selling_price_at_distribution) as total_revenue')
        )
            ->join('items', 'distribution_items.item_id', '=', 'items.id')
            ->join('distribution_transactions', 'distribution_transactions.id', '=', 'distribution_items.transaction_id')
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->where('distribution_items.quantity', '>', 0)
            ->groupBy('distribution_items.item_id');

        if ($categoryId) {
            $distQuery->where('items.category_id', $categoryId);
        }

        if ($period) {
            $distQuery->leftJoin('distribution_schedules', 'distribution_transactions.schedule_id', '=', 'distribution_schedules.id')
                ->whereRaw('COALESCE(distribution_transactions.period, distribution_schedules.period) = ?', [$period]);
        }

        $merged = [];
        foreach ($distQuery->get() as $row) {
            $id = (int) $row->item_id;
            $merged[$id] = (object) [
                'item_id' => $id,
                'qty_sold' => (int) $row->qty_sold,
                'total_hpp' => (float) $row->total_hpp,
                'total_revenue' => (float) $row->total_revenue,
            ];
        }

        if (! $period) {
            $retailQuery = DB::table('retail_sale_items')
                ->join('retail_sales', 'retail_sale_items.retail_sale_id', '=', 'retail_sales.id')
                ->join('items', 'retail_sale_items.item_id', '=', 'items.id')
                ->select(
                    'retail_sale_items.item_id',
                    DB::raw('SUM(retail_sale_items.quantity) as qty_sold'),
                    DB::raw('SUM(retail_sale_items.line_hpp) as total_hpp'),
                    DB::raw('SUM(retail_sale_items.line_total) as total_revenue')
                )
                ->where('retail_sales.status', 'completed')
                ->whereNull('retail_sales.deleted_at')
                ->where('retail_sale_items.quantity', '>', 0)
                ->groupBy('retail_sale_items.item_id');

            if ($categoryId) {
                $retailQuery->where('items.category_id', $categoryId);
            }

            foreach ($retailQuery->get() as $row) {
                $id = (int) $row->item_id;
                if (! isset($merged[$id])) {
                    $merged[$id] = (object) [
                        'item_id' => $id,
                        'qty_sold' => (int) $row->qty_sold,
                        'total_hpp' => (float) $row->total_hpp,
                        'total_revenue' => (float) $row->total_revenue,
                    ];
                } else {
                    $merged[$id]->qty_sold += (int) $row->qty_sold;
                    $merged[$id]->total_hpp += (float) $row->total_hpp;
                    $merged[$id]->total_revenue += (float) $row->total_revenue;
                }
            }
        }

        return collect(array_values($merged));
    }

    public function getDistributionRecap(?string $period = null, ?int $studyProgramId = null, ?int $generationId = null): Collection
    {
        $receivedSub = DB::table('distribution_transactions')
            ->select('students.study_program_id',
                DB::raw('COUNT(DISTINCT distribution_transactions.student_id) as total_received'))
            ->join('students', 'students.id', '=', 'distribution_transactions.student_id')
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->when($generationId, fn ($q) => $q->where('students.generation_id', $generationId));

        if ($period) {
            $receivedSub->whereExists(function ($eligSub) use ($period) {
                $eligSub->select(DB::raw(1))
                    ->from('eligibility_records')
                    ->whereColumn('eligibility_records.student_id', '=', 'students.id')
                    ->where('eligibility_records.is_eligible', 1)
                    ->where('eligibility_records.period', '=', $period);
            })->where(function ($q) use ($period) {
                $q->where('distribution_transactions.entitlement_period', $period)
                    ->orWhere(function ($legacy) use ($period) {
                        $legacy->whereNull('distribution_transactions.entitlement_period')
                            ->where(function ($sub) use ($period) {
                                $sub->where('distribution_transactions.period', $period)
                                    ->orWhereExists(function ($sSub) use ($period) {
                                        $sSub->select(DB::raw(1))
                                            ->from('distribution_schedules')
                                            ->whereColumn('distribution_schedules.id', '=', 'distribution_transactions.schedule_id')
                                            ->where('distribution_schedules.period', '=', $period);
                                    });
                            });
                    });
            });
        }

        $receivedSub->groupBy('students.study_program_id');

        $eligibleSub = DB::table('eligibility_records')
            ->join('students', 'students.id', '=', 'eligibility_records.student_id')
            ->where('eligibility_records.is_eligible', 1)
            ->when(filled($period), fn ($q) => $q->where('eligibility_records.period', $period))
            ->when($generationId, fn ($q) => $q->where('students.generation_id', $generationId))
            ->where(function ($q) use ($period) {
                $q->where(function ($active) {
                    $active->whereNull('students.deleted_at')
                        ->where('students.status', 'active');
                })->orWhereExists(function ($txSub) use ($period) {
                    $txSub->select(DB::raw(1))
                        ->from('distribution_transactions')
                        ->whereColumn('distribution_transactions.student_id', '=', 'students.id')
                        ->whereIn('distribution_transactions.status', ['completed', 'partial'])
                        ->whereNull('distribution_transactions.deleted_at')
                        ->when(filled($period), function ($pq) use ($period) {
                            $pq->where(function ($sub) use ($period) {
                                $sub->where('distribution_transactions.period', $period)
                                    ->orWhere('distribution_transactions.entitlement_period', $period)
                                    ->orWhereExists(function ($sSub) use ($period) {
                                        $sSub->select(DB::raw(1))
                                            ->from('distribution_schedules')
                                            ->whereColumn('distribution_schedules.id', '=', 'distribution_transactions.schedule_id')
                                            ->where('distribution_schedules.period', '=', $period);
                                    });
                            });
                        });
                });
            })
            ->groupBy('students.study_program_id')
            ->select('students.study_program_id', DB::raw('COUNT(DISTINCT students.id) as total_eligible'));

        $query = DB::table('study_programs')
            ->select(
                'study_programs.id',
                'study_programs.name as study_program_name',
                DB::raw('COALESCE(eligible.total_eligible, 0) as total_eligible'),
                DB::raw('COALESCE(received.total_received, 0) as total_received'),
                DB::raw('CASE WHEN COALESCE(eligible.total_eligible, 0) > COALESCE(received.total_received, 0) THEN COALESCE(eligible.total_eligible, 0) - COALESCE(received.total_received, 0) ELSE 0 END as not_received')
            )
            ->leftJoinSub($eligibleSub, 'eligible', 'eligible.study_program_id', '=', 'study_programs.id')
            ->leftJoinSub($receivedSub, 'received', 'received.study_program_id', '=', 'study_programs.id')
            ->where(function ($q) {
                $q->whereNotNull('eligible.total_eligible')->orWhereNotNull('received.total_received');
            });

        if ($studyProgramId) {
            $query->where('study_programs.id', $studyProgramId);
        }

        return $query->orderBy('study_programs.name')->get();
    }

    public function getSizeDistributionData(): Collection
    {
        return DB::table('student_size_items')
            ->join('items', 'student_size_items.item_id', '=', 'items.id')
            ->select(
                'items.name as item_name',
                'student_size_items.size',
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('items.name', 'student_size_items.size')
            ->orderBy('items.name')
            ->orderBy('student_size_items.size')
            ->get();
    }

    public function getStockCardData(string $itemCode, ?string $startDate = null, ?string $endDate = null): Collection
    {
        $items = Item::where('code', $itemCode)->get();

        if ($items->isEmpty()) {
            return collect();
        }

        $movements = StockMovement::with(['item', 'variant'])
            ->whereIn('item_id', $items->pluck('id'))
            ->orderBy('created_at')
            ->orderBy('id');

        if ($startDate) {
            $movements->whereDate('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $movements->whereDate('created_at', '<=', $endDate);
        }

        return $movements->get();
    }

    public function getLossReportData(?string $period = null, ?string $category = null): Collection
    {
        $fifoMovementSub = DB::table('stock_movements')
            ->select(
                'reference_id',
                'item_id',
                DB::raw('COALESCE(variant_id, 0) as variant_key'),
                DB::raw('SUM(quantity * hpp) / NULLIF(SUM(quantity), 0) as fifo_hpp')
            )
            ->where('reference_type', StockOpname::class)
            ->where('type', 'OUT')
            ->whereNull('deleted_at')
            ->groupBy('reference_id', 'item_id', DB::raw('COALESCE(variant_id, 0)'));

        $rowHppSql = 'COALESCE(NULLIF(fifo_mov.fifo_hpp, 0), NULLIF(stock_balances.last_hpp, 0), items.hpp, 0)';
        $lossQtySql = 'CASE WHEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) < 0 THEN (stock_opname_items.system_quantity - stock_opname_items.physical_quantity) ELSE 0 END';
        $surplusQtySql = 'CASE WHEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) > 0 THEN (stock_opname_items.physical_quantity - stock_opname_items.system_quantity) ELSE 0 END';

        $query = StockOpnameItem::select(
            'items.name as item_name',
            'item_categories.label as category_name',
            'item_categories.code as category_code',
            DB::raw("COALESCE(SUM(CASE WHEN ({$lossQtySql}) > 0 THEN ({$lossQtySql}) * ({$rowHppSql}) ELSE 0 END) / NULLIF(SUM({$lossQtySql}), 0), AVG(NULLIF(fifo_mov.fifo_hpp, 0)), AVG(NULLIF(stock_balances.last_hpp, 0)), MAX(items.hpp), 0) as hpp"),
            DB::raw("SUM({$lossQtySql}) as qty_loss"),
            DB::raw("SUM({$surplusQtySql}) as qty_surplus"),
            DB::raw("SUM(({$lossQtySql}) * ({$rowHppSql})) as total_loss_value"),
            DB::raw("SUM(({$surplusQtySql}) * ({$rowHppSql})) as total_surplus_value")
        )
            ->join('items', 'stock_opname_items.item_id', '=', 'items.id')
            ->leftJoin('item_categories', 'items.category_id', '=', 'item_categories.id')
            ->leftJoinSub($fifoMovementSub, 'fifo_mov', function ($join) {
                $join->on('fifo_mov.reference_id', '=', 'stock_opname_items.stock_opname_id')
                    ->on('fifo_mov.item_id', '=', 'stock_opname_items.item_id')
                    ->whereRaw('fifo_mov.variant_key = COALESCE(stock_opname_items.variant_id, 0)');
            })
            ->leftJoin('stock_balances', function ($join) {
                $join->on('stock_balances.item_id', '=', 'stock_opname_items.item_id')
                    ->whereRaw('COALESCE(stock_balances.variant_id, 0) = COALESCE(stock_opname_items.variant_id, 0)');
            })
            ->groupBy('items.id', 'items.name', 'item_categories.label', 'item_categories.code')
            ->orderBy('items.name');

        $query->whereHas('stockOpname', function ($q) use ($period) {
            $q->where('status', 'approved');
            if ($period) {
                $q->where('period', $period);
            }
        });

        if ($category) {
            $query->where('item_categories.code', $category);
        }

        return $query->get();
    }

    public function getDashboardViewData(): array
    {
        $minDist = DB::table('distribution_transactions')->whereNull('deleted_at')->selectRaw('MIN(COALESCE(pickup_time, created_at)) as d')->value('d');
        $maxDist = DB::table('distribution_transactions')->whereNull('deleted_at')->selectRaw('MAX(COALESCE(pickup_time, created_at)) as d')->value('d');
        $minRetail = DB::table('retail_sales')->whereNull('deleted_at')->where('status', 'completed')->min('sold_at');
        $maxRetail = DB::table('retail_sales')->whereNull('deleted_at')->where('status', 'completed')->max('sold_at');

        $minDate = collect([$minDist, $minRetail])->filter()->min();
        $maxDate = collect([$maxDist, $maxRetail])->filter()->max();

        $defaultStart = $minDate ? Carbon::parse($minDate)->toDateString() : now()->startOfMonth()->toDateString();
        $defaultEnd = $maxDate ? Carbon::parse($maxDate)->toDateString() : now()->toDateString();

        $categories = ItemCategory::hydrate(
            cache()->remember('report-categories-options', 3600, fn () => ItemCategory::orderBy('code', 'asc')->get(['id', 'code', 'label'])->toArray())
        );

        return compact('defaultStart', 'defaultEnd', 'categories');
    }

    public function getDashboardAnalyticsData(?string $startDate = null, ?string $endDate = null, ?int $categoryId = null, ?int $itemId = null): array
    {
        $start = $startDate ? Carbon::parse($startDate)->startOfDay() : null;
        $end = $endDate ? Carbon::parse($endDate)->endOfDay() : null;

        // 1. KPI Sold Data (Distribution + Retail POS consolidated — Poin 14)
        $soldQuery = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->select('i.category_id', DB::raw('SUM(di.quantity) as total_sold'))
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->when($start, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) >= ?', [$start]))
            ->when($end, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) <= ?', [$end]))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('di.item_id', $itemId));

        $distSoldByCat = $soldQuery->groupBy('i.category_id')->pluck('total_sold', 'i.category_id');

        $retailSoldByCat = DB::table('retail_sale_items as rsi')
            ->join('retail_sales as rs', 'rs.id', '=', 'rsi.retail_sale_id')
            ->join('items as i', 'i.id', '=', 'rsi.item_id')
            ->select('i.category_id', DB::raw('SUM(rsi.quantity) as total_sold'))
            ->where('rs.status', 'completed')
            ->whereNull('rs.deleted_at')
            ->when($start, fn ($q) => $q->where('rs.sold_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('rs.sold_at', '<=', $end))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('rsi.item_id', $itemId))
            ->groupBy('i.category_id')
            ->pluck('total_sold', 'i.category_id');

        // 2. KPI Stock Data
        $stockQuery = DB::table('stock_balances as sb')
            ->join('items as i', 'i.id', '=', 'sb.item_id')
            ->select('i.category_id', DB::raw('SUM(sb.quantity) as total_stock'))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('sb.item_id', $itemId));

        $stockData = $stockQuery->groupBy('i.category_id')->pluck('total_stock', 'i.category_id');

        // 3. Build KPIs
        $categoriesList = DB::table('item_categories')->orderBy('code')->get();
        $kpis = [];
        $grandTotalSold = 0;
        $grandTotalStock = 0;

        foreach ($categoriesList as $cat) {
            $catId = $cat->id;
            $key = strtolower($cat->code);

            $sold = (int) ($distSoldByCat[$catId] ?? 0) + (int) ($retailSoldByCat[$catId] ?? 0);
            $stock = (int) ($stockData[$catId] ?? 0);

            $kpis[$key] = [
                'sold' => $sold,
                'stock' => $stock,
            ];

            $grandTotalSold += $sold;
            $grandTotalStock += $stock;
        }

        $kpis['grand_total'] = [
            'sold' => $grandTotalSold,
            'stock' => $grandTotalStock,
        ];

        // 4 & 5. Consolidated Unit Sold & Revenue by Item (Distribution + Retail POS)
        $distItemStats = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->select(
                'i.id',
                'i.name',
                DB::raw('SUM(di.quantity) as total_sold'),
                DB::raw('SUM(di.quantity * di.selling_price_at_distribution) as total_revenue')
            )
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->when($start, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) >= ?', [$start]))
            ->when($end, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) <= ?', [$end]))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('di.item_id', $itemId))
            ->groupBy('i.id', 'i.name')
            ->get();

        $retailItemStats = DB::table('retail_sale_items as rsi')
            ->join('retail_sales as rs', 'rs.id', '=', 'rsi.retail_sale_id')
            ->join('items as i', 'i.id', '=', 'rsi.item_id')
            ->select(
                'i.id',
                'i.name',
                DB::raw('SUM(rsi.quantity) as total_sold'),
                DB::raw('SUM(rsi.line_total) as total_revenue')
            )
            ->where('rs.status', 'completed')
            ->whereNull('rs.deleted_at')
            ->when($start, fn ($q) => $q->where('rs.sold_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('rs.sold_at', '<=', $end))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('rsi.item_id', $itemId))
            ->groupBy('i.id', 'i.name')
            ->get();

        $mergedItemStats = [];
        foreach ($distItemStats->concat($retailItemStats) as $row) {
            $id = (int) $row->id;
            if (! isset($mergedItemStats[$id])) {
                $mergedItemStats[$id] = [
                    'name' => (string) $row->name,
                    'total_sold' => 0,
                    'total_revenue' => 0.0,
                ];
            }
            $mergedItemStats[$id]['total_sold'] += (int) $row->total_sold;
            $mergedItemStats[$id]['total_revenue'] += (float) $row->total_revenue;
        }

        $mergedCollection = collect(array_values($mergedItemStats));
        $c1Data = $mergedCollection->sortByDesc('total_sold')->take(15)->values();

        $chart1 = [
            'labels' => $c1Data->pluck('name')->toArray(),
            'datasets' => [
                [
                    'label' => 'Unit Sold',
                    'data' => $c1Data->pluck('total_sold')->map(fn ($v) => (int) $v)->toArray(),
                    'backgroundColor' => '#980416',
                    'borderRadius' => 4,
                ],
            ],
        ];

        $c2Data = $mergedCollection->sortByDesc('total_revenue')->take(15)->values();

        $chart2 = [
            'labels' => $c2Data->pluck('name')->toArray(),
            'datasets' => [
                [
                    'label' => 'Revenue',
                    'data' => $c2Data->pluck('total_revenue')->map(fn ($v) => (int) round($v))->toArray(),
                    'backgroundColor' => '#10B981',
                    'borderRadius' => 4,
                ],
            ],
        ];

        // 6. Chart 3: Combo Chart (Revenue & Unit Sold by Month — Distribution + Retail POS)
        $driver = DB::connection()->getDriverName();
        $isPgsql = $driver === 'pgsql';
        $isSqlite = $driver === 'sqlite';

        $formatMonth = function (string $col) use ($isPgsql, $isSqlite): array {
            if ($isPgsql) {
                return ["TO_CHAR({$col}, 'YYYY-MM') as month_val", "TO_CHAR({$col}, 'Mon-YY') as month_label"];
            }
            if ($isSqlite) {
                return ["strftime('%Y-%m', {$col}) as month_val", "strftime('%m-%Y', {$col}) as month_label"];
            }

            return ["DATE_FORMAT({$col}, '%Y-%m') as month_val", "DATE_FORMAT({$col}, '%b-%y') as month_label"];
        };

        [$distMonthVal, $distMonthLabel] = $formatMonth('COALESCE(dt.pickup_time, dt.created_at)');
        $distMonthly = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->select(
                DB::raw($distMonthVal),
                DB::raw($distMonthLabel),
                DB::raw('SUM(di.quantity) as total_sold'),
                DB::raw('SUM(di.quantity * di.selling_price_at_distribution) as total_revenue')
            )
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->when($start, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) >= ?', [$start]))
            ->when($end, fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) <= ?', [$end]))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('di.item_id', $itemId))
            ->groupBy('month_val', 'month_label')
            ->get();

        [$retailMonthVal, $retailMonthLabel] = $formatMonth('rs.sold_at');
        $retailMonthly = DB::table('retail_sale_items as rsi')
            ->join('retail_sales as rs', 'rs.id', '=', 'rsi.retail_sale_id')
            ->join('items as i', 'i.id', '=', 'rsi.item_id')
            ->select(
                DB::raw($retailMonthVal),
                DB::raw($retailMonthLabel),
                DB::raw('SUM(rsi.quantity) as total_sold'),
                DB::raw('SUM(rsi.line_total) as total_revenue')
            )
            ->where('rs.status', 'completed')
            ->whereNull('rs.deleted_at')
            ->when($start, fn ($q) => $q->where('rs.sold_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('rs.sold_at', '<=', $end))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('rsi.item_id', $itemId))
            ->groupBy('month_val', 'month_label')
            ->get();

        $mergedMonthly = [];
        foreach ($distMonthly->concat($retailMonthly) as $row) {
            $mKey = (string) $row->month_val;
            if (! isset($mergedMonthly[$mKey])) {
                $mergedMonthly[$mKey] = [
                    'month_val' => $mKey,
                    'month_label' => (string) $row->month_label,
                    'total_sold' => 0,
                    'total_revenue' => 0.0,
                ];
            }
            $mergedMonthly[$mKey]['total_sold'] += (int) $row->total_sold;
            $mergedMonthly[$mKey]['total_revenue'] += (float) $row->total_revenue;
        }
        ksort($mergedMonthly);
        $c3Data = collect(array_values($mergedMonthly));

        $chart3 = [
            'labels' => $c3Data->pluck('month_label')->toArray(),
            'datasets' => [
                [
                    'type' => 'bar',
                    'label' => 'Revenue',
                    'data' => $c3Data->pluck('total_revenue')->map(fn ($v) => (int) round($v))->toArray(),
                    'backgroundColor' => '#980416',
                    'yAxisID' => 'y',
                    'borderRadius' => 4,
                ],
                [
                    'type' => 'line',
                    'label' => 'Unit Sold',
                    'data' => $c3Data->pluck('total_sold')->map(fn ($v) => (int) $v)->toArray(),
                    'borderColor' => '#2563EB',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.1)',
                    'yAxisID' => 'y1',
                    'tension' => 0.4,
                    'fill' => true,
                ],
            ],
        ];

        // 7. Chart 4: Available Stock
        $c4Query = DB::table('stock_balances as sb')
            ->join('items as i', 'i.id', '=', 'sb.item_id')
            ->select('i.name', DB::raw('SUM(sb.quantity) as total_stock'))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('sb.item_id', $itemId));

        $c4Data = $c4Query->groupBy('i.id', 'i.name')
            ->orderByDesc('total_stock')
            ->limit(15)
            ->get();

        $chart4 = [
            'labels' => $c4Data->pluck('name')->toArray(),
            'datasets' => [
                [
                    'label' => 'Available Stock',
                    'data' => $c4Data->pluck('total_stock')->map(fn ($v) => (int) $v)->toArray(),
                    'backgroundColor' => '#F59E0B',
                    'borderRadius' => 4,
                ],
            ],
        ];

        // 8. Chart 5: Value Stock (Actual FIFO batch valuation -> fallback last_hpp -> items.hpp)
        $batchValuationSub = DB::table('stock_batches')
            ->whereNull('deleted_at')
            ->where('quantity_remaining', '>', 0)
            ->select('item_id', DB::raw('SUM(quantity_remaining * unit_hpp) as batch_value'))
            ->groupBy('item_id');

        $balanceValuationSub = DB::table('stock_balances')
            ->select('item_id', DB::raw('SUM(quantity * last_hpp) as balance_value'))
            ->groupBy('item_id');

        $c5Data = DB::table('items as i')
            ->leftJoinSub($batchValuationSub, 'bv', 'bv.item_id', '=', 'i.id')
            ->leftJoinSub($balanceValuationSub, 'bl', 'bl.item_id', '=', 'i.id')
            ->select(
                'i.name',
                DB::raw('COALESCE(NULLIF(bv.batch_value, 0), bl.balance_value, 0) as total_value')
            )
            ->whereRaw('COALESCE(NULLIF(bv.batch_value, 0), bl.balance_value, 0) > 0')
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->when($itemId, fn ($q) => $q->where('i.id', $itemId))
            ->orderByDesc('total_value')
            ->limit(15)
            ->get();

        $chart5 = [
            'labels' => $c5Data->pluck('name')->toArray(),
            'datasets' => [
                [
                    'label' => 'Value Stock (Rp)',
                    'data' => $c5Data->pluck('total_value')->map(fn ($v) => (int) round($v))->toArray(),
                    'backgroundColor' => '#3B82F6',
                    'borderRadius' => 4,
                ],
            ],
        ];

        // 9. Chart 6: % Unit Sold (Top 8 consolidated Distribution + Retail POS)
        $c6Data = $mergedCollection->sortByDesc('total_sold')->take(8)->values();

        $colors = [
            '#980416', // Maroon
            '#3B82F6', // Blue
            '#10B981', // Green
            '#F59E0B', // Amber
            '#EC4899', // Pink
            '#8B5CF6', // Purple
            '#06B6D4', // Cyan
            '#6B7280', // Gray
        ];

        $chart6 = [
            'labels' => $c6Data->pluck('name')->toArray(),
            'datasets' => [
                [
                    'data' => $c6Data->pluck('total_sold')->map(fn ($v) => (int) $v)->toArray(),
                    'backgroundColor' => array_slice($colors, 0, $c6Data->count()),
                    'borderWidth' => 2,
                    'borderColor' => '#ffffff',
                ],
            ],
        ];

        return [
            'kpis' => $kpis,
            'chart1' => $chart1,
            'chart2' => $chart2,
            'chart3' => $chart3,
            'chart4' => $chart4,
            'chart5' => $chart5,
            'chart6' => $chart6,
        ];
    }

    /**
     * Poin 9: Summary Stock Out per Item Size (combines Student Distribution + Retail POS).
     *
     * @return array{
     *     sizes: list<string>,
     *     rows: Collection<int, array{item_name: string, item_code: string, category_code: string, counts_by_size: array<string, int>, total_out: int}>
     * }
     */
    public function getStockOutBySizeSummary(?string $category = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $distRows = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.category_id')
            ->leftJoin('item_variants as iv', 'iv.id', '=', 'di.variant_id')
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->where('di.quantity', '>', 0)
            ->when(filled($category), fn ($q) => $q->where('ic.code', $category))
            ->when(filled($startDate), fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) >= ?', [$startDate.' 00:00:00']))
            ->when(filled($endDate), fn ($q) => $q->whereRaw('COALESCE(dt.pickup_time, dt.created_at) <= ?', [$endDate.' 23:59:59']))
            ->select(
                'i.name as item_name',
                'i.code as item_code',
                DB::raw("COALESCE(ic.code, '-') as category_code"),
                DB::raw("COALESCE(NULLIF(iv.size_label, ''), NULLIF(di.actual_size, ''), NULLIF(di.expected_size, ''), 'All Size') as size_label"),
                DB::raw('SUM(di.quantity) as total_qty')
            )
            ->groupBy('i.name', 'i.code', 'ic.code', 'iv.size_label', 'di.actual_size', 'di.expected_size')
            ->get();

        $retailRows = DB::table('retail_sale_items as rsi')
            ->join('retail_sales as rs', 'rs.id', '=', 'rsi.retail_sale_id')
            ->join('items as i', 'i.id', '=', 'rsi.item_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.category_id')
            ->where('rs.status', 'completed')
            ->whereNull('rs.deleted_at')
            ->where('rsi.quantity', '>', 0)
            ->when(filled($category), fn ($q) => $q->where('ic.code', $category))
            ->when(filled($startDate), fn ($q) => $q->where('rs.sold_at', '>=', $startDate.' 00:00:00'))
            ->when(filled($endDate), fn ($q) => $q->where('rs.sold_at', '<=', $endDate.' 23:59:59'))
            ->select(
                'i.name as item_name',
                'i.code as item_code',
                DB::raw("COALESCE(ic.code, '-') as category_code"),
                DB::raw("COALESCE(NULLIF(rsi.size_snapshot, ''), 'All Size') as size_label"),
                DB::raw('SUM(rsi.quantity) as total_qty')
            )
            ->groupBy('i.name', 'i.code', 'ic.code', 'rsi.size_snapshot')
            ->get();

        $sizeSet = [];
        $grouped = [];

        foreach ($distRows->concat($retailRows) as $row) {
            $key = $row->item_code.'|'.$row->item_name;
            $sizeLabel = trim((string) $row->size_label) ?: 'All Size';
            $sizeSet[$sizeLabel] = true;

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'item_name' => (string) $row->item_name,
                    'item_code' => (string) $row->item_code,
                    'category_code' => (string) $row->category_code,
                    'counts_by_size' => [],
                    'total_out' => 0,
                ];
            }

            $qty = (int) $row->total_qty;
            $grouped[$key]['counts_by_size'][$sizeLabel] = ($grouped[$key]['counts_by_size'][$sizeLabel] ?? 0) + $qty;
            $grouped[$key]['total_out'] += $qty;
        }

        $preferredOrder = ['XS', 'S', 'M', 'L', 'XL', '2XL', 'XXL', '3XL', 'XXXL', '4XL', '5XL'];
        $sizes = array_keys($sizeSet);
        usort($sizes, function (string $a, string $b) use ($preferredOrder): int {
            $ia = array_search(strtoupper($a), $preferredOrder, true);
            $ib = array_search(strtoupper($b), $preferredOrder, true);
            if ($ia !== false && $ib !== false) {
                return $ia <=> $ib;
            }
            if ($ia !== false) {
                return -1;
            }
            if ($ib !== false) {
                return 1;
            }

            return strnatcasecmp($a, $b);
        });

        $rows = collect(array_values($grouped))->sortBy(['category_code', 'item_name'])->values();

        return [
            'sizes' => $sizes,
            'rows' => $rows,
        ];
    }

    /**
     * Poin 13: Student Uniform Checklist Matrix Report (✓ / — / Status Akhir).
     * Includes soft-deleted students who already received distributions in historical periods (Poin 18).
     *
     * @return array{
     *     columns: array<string, string>,
     *     rows: Collection<int, array{nim: string, name: string, study_program: string, student_level_label: string, marks: array<string, string>, status_label: string, status_type: string}>
     * }
     */
    public function getStudentChecklistMatrix(?string $period = null, ?int $studyProgramId = null, ?int $generationId = null): array
    {
        $entitlementService = app(EntitlementService::class);

        $students = Student::withTrashed()
            ->with(['studyProgram.faculty', 'generation', 'studentLevel', 'eligibilities', 'semesterHistories'])
            ->when($studyProgramId, fn ($q) => $q->where('study_program_id', $studyProgramId))
            ->when($generationId, fn ($q) => $q->where('generation_id', $generationId))
            ->where(function ($q) use ($period) {
                $q->whereHas('eligibilities', function ($eq) use ($period) {
                    $eq->where('is_eligible', true)
                        ->when(filled($period), fn ($pq) => $pq->where('period', $period));
                })->orWhereHas('distributionTransactions', function ($tq) use ($period) {
                    $tq->whereIn('status', ['completed', 'partial'])
                        ->when(filled($period), fn ($pq) => $pq->where(function ($sub) use ($period) {
                            $sub->where('period', $period)->orWhere('entitlement_period', $period);
                        }));
                });
            })
            ->orderBy('nim')
            ->get();

        if ($students->isEmpty()) {
            return ['columns' => [], 'rows' => collect()];
        }

        $studentIds = $students->pluck('id')->all();
        $takenRows = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->leftJoin('distribution_schedules as ds', 'ds.id', '=', 'dt.schedule_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->whereIn('dt.student_id', $studentIds)
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->when(filled($period), function ($q) use ($period) {
                $q->where(function ($sub) use ($period) {
                    $sub->where('dt.period', $period)
                        ->orWhere('dt.entitlement_period', $period)
                        ->orWhere(function ($legacy) use ($period) {
                            $legacy->whereNull('dt.entitlement_period')
                                ->where('ds.period', $period);
                        });
                });
            })
            ->select('dt.student_id', 'i.base_code', 'i.code', 'i.name', DB::raw('SUM(di.quantity) as total_qty'))
            ->groupBy('dt.student_id', 'i.base_code', 'i.code', 'i.name')
            ->get()
            ->groupBy('student_id');

        $columns = [];
        $matrixRows = collect();
        $preloadedEntitlements = $entitlementService->preloadActiveEntitlements(['items.item']);

        foreach ($students as $student) {
            $eligRecord = filled($period)
                ? $student->eligibilities->firstWhere('period', $period)
                : $student->eligibilities->where('is_eligible', true)->sortByDesc('id')->first();

            $targetPeriod = $eligRecord?->period ?: $period;
            $targetLevel = $eligRecord?->student_level ?: $student->student_level;
            $probeStudent = $student;
            if ($targetLevel && $targetLevel !== $student->student_level) {
                $hist = $student->semesterHistories
                    ->first(fn ($h) => $h->student_level === $targetLevel && (! $targetPeriod || $h->period === $targetPeriod))
                    ?? $student->semesterHistories->where('student_level', $targetLevel)->sortByDesc('id')->first();
                if ($hist && ($hist->study_program_id !== $student->study_program_id || $hist->generation_id !== $student->generation_id)) {
                    $probeStudent = $student->replicate(['entitlement_code']);
                    $probeStudent->study_program_id = $hist->study_program_id ?? $student->study_program_id;
                    $probeStudent->generation_id = $hist->generation_id ?? $student->generation_id;
                }
            }
            $entitlement = $entitlementService->resolveFromPreloaded($preloadedEntitlements, $probeStudent, $targetLevel);

            $studentTaken = $takenRows->get($student->id, collect());
            $takenByKey = [];
            foreach ($studentTaken as $tr) {
                $k = $tr->base_code ?: $tr->code;
                $takenByKey[$k] = ($takenByKey[$k] ?? 0) + (int) $tr->total_qty;
            }

            $marks = [];
            $entitledCount = 0;
            $fulfilledCount = 0;
            $anyTaken = false;
            $missingNames = [];

            if ($entitlement && $entitlement->items->isNotEmpty()) {
                foreach ($entitlement->items as $entItem) {
                    $item = $entItem->item;
                    if (! $item) {
                        continue;
                    }
                    if ($student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                        continue;
                    }

                    $colKey = $item->base_code ?: $item->code;
                    $columns[$colKey] ??= $item->name;

                    $need = (int) $entItem->quantity;
                    $got = (int) ($takenByKey[$colKey] ?? 0);
                    $entitledCount++;

                    if ($got >= $need) {
                        $marks[$colKey] = '✓';
                        $fulfilledCount++;
                        $anyTaken = true;
                    } elseif ($got > 0) {
                        $marks[$colKey] = "{$got}/{$need}";
                        $anyTaken = true;
                        $missingNames[] = $item->name;
                    } else {
                        $marks[$colKey] = '—';
                        $missingNames[] = $item->name;
                    }
                }
            }

            if ($entitledCount > 0 && $fulfilledCount === $entitledCount) {
                $statusLabel = 'Lengkap';
                $statusType = 'success';
            } elseif ($anyTaken) {
                $statusLabel = 'Sebagian (Kurang: '.implode(', ', array_slice($missingNames, 0, 2)).')';
                $statusType = 'warning';
            } else {
                $statusLabel = 'Belum Ambil';
                $statusType = 'danger';
            }

            $levelLabel = preg_match('/^Y(\d+)S(\d+)$/i', (string) $targetLevel, $m)
                ? 'Year '.$m[1].' Sem '.$m[2]
                : (string) ($targetLevel ?? '-');

            $matrixRows->push([
                'nim' => $student->nim,
                'name' => $student->name.($student->trashed() || $student->status === 'non_active' ? ' [Non-Aktif/DO]' : ''),
                'study_program' => $student->studyProgram?->name ?? '-',
                'period' => $period ?: ($eligRecord?->period ?: '-'),
                'student_level_label' => $levelLabel,
                'marks' => $marks,
                'status_label' => $statusLabel,
                'status_type' => $statusType,
            ]);
        }

        return [
            'columns' => $columns,
            'rows' => $matrixRows,
        ];
    }

    /**
     * Poin 15, Poin 18, Poin 20: Per-individual student distribution recap & permanent historical audit.
     * Shows NIM, Name, Study Program, Level at distribution (Year 1 Sem 1), SY Period, Items + Sizes,
     * Pickup Timestamp, and Status — fully preserving DO / deactivated students via snapshots + withTrashed().
     *
    /**
     * Detailed per-student monitoring & historical audit comparing Entitlement vs Received vs Remaining (Missing).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getStudentDistributionRecapDetails(
        ?string $period = null,
        ?int $studyProgramId = null,
        ?int $generationId = null,
        ?string $search = null,
        ?string $pickupStatus = null
    ): Collection {
        $entitlementService = app(EntitlementService::class);
        $preloadedEntitlements = $entitlementService->preloadActiveEntitlements(['items.item']);

        $txs = DistributionTransaction::with([
            'student' => fn ($q) => $q->withTrashed()->with(['studyProgram.faculty', 'eligibilities', 'semesterHistories.studyProgram.faculty']),
            'schedule',
            'items.item',
        ])
            ->whereIn('status', ['completed', 'partial'])
            ->when(filled($period), function ($q) use ($period) {
                $q->where(function ($sub) use ($period) {
                    $sub->where('period', $period)
                        ->orWhere('entitlement_period', $period)
                        ->orWhereHas('schedule', fn ($sq) => $sq->where('period', $period));
                });
            })
            ->when($studyProgramId, function ($q) use ($studyProgramId) {
                $q->whereHas('student', fn ($sq) => $sq->withTrashed()->where('study_program_id', $studyProgramId));
            })
            ->when($generationId, function ($q) use ($generationId) {
                $q->whereHas('student', fn ($sq) => $sq->withTrashed()->where('generation_id', $generationId));
            })
            ->orderByDesc('pickup_time')
            ->get();

        // When filtered by pickup period, ensure earlier partial installments sharing the same
        // entitlement_period + student_level are included so cumulative progress is exact.
        if (filled($period) && $txs->isNotEmpty()) {
            $crossPairs = $txs
                ->filter(fn (DistributionTransaction $t): bool => filled($t->entitlement_period) && $t->entitlement_period !== $period)
                ->map(fn (DistributionTransaction $t): array => [
                    'student_id' => $t->student_id,
                    'entitlement_period' => $t->entitlement_period,
                ])
                ->unique(fn (array $pair): string => $pair['student_id'].'|'.$pair['entitlement_period'])
                ->values();

            if ($crossPairs->isNotEmpty()) {
                $existingTxIds = $txs->pluck('id')->all();
                $extraTxs = DistributionTransaction::with([
                    'student' => fn ($q) => $q->withTrashed()->with(['studyProgram.faculty', 'eligibilities', 'semesterHistories.studyProgram.faculty']),
                    'schedule',
                    'items.item',
                ])
                    ->whereIn('status', ['completed', 'partial'])
                    ->whereNotIn('id', $existingTxIds)
                    ->where(function ($q) use ($crossPairs) {
                        foreach ($crossPairs as $pair) {
                            $q->orWhere(function ($sub) use ($pair) {
                                $sub->where('student_id', $pair['student_id'])
                                    ->where('entitlement_period', $pair['entitlement_period']);
                            });
                        }
                    })
                    ->get();

                $txs = $txs->concat($extraTxs)->sortByDesc('pickup_time')->values();
            }
        }

        $receivedStudentKeys = [];
        $groupedTxs = [];

        foreach ($txs as $tx) {
            $txPeriod = $tx->period ?: ($tx->schedule?->period ?: '-');
            $entPeriod = $tx->entitlement_period ?: $txPeriod;
            $matchedElig = $tx->student
                ? ($tx->student->eligibilities->first(fn ($e) => $e->period === $entPeriod && filled($e->student_level))
                    ?? $tx->student->eligibilities->firstWhere('period', $entPeriod))
                : null;
            $matchedHist = ($tx->student && ! $tx->student_level_at_distribution && ! $matchedElig?->student_level)
                ? $tx->student->semesterHistories->firstWhere('period', $entPeriod)
                : null;
            $levelRaw = $tx->student_level_at_distribution
                ?: $matchedElig?->student_level
                ?: $tx->schedule?->student_level
                ?: $matchedHist?->student_level
                ?: $tx->student?->student_level;
            $levelKey = (string) ($levelRaw ?? '');

            $receivedStudentKeys[$tx->student_id.'|'.$entPeriod.'|'.$levelKey] = true;
            $receivedStudentKeys[$tx->student_id.'|'.$txPeriod.'|'.$levelKey] = true;
            if ($levelKey === '') {
                $receivedStudentKeys[$tx->student_id.'|'.$entPeriod] = true;
                $receivedStudentKeys[$tx->student_id.'|'.$txPeriod] = true;
            }

            $groupKey = $tx->student_id.'|'.$entPeriod.'|'.$levelKey;
            $groupedTxs[$groupKey] ??= [
                'student' => $tx->student,
                'nim' => $tx->display_student_nim,
                'name' => $tx->display_student_name,
                'study_program_name' => $tx->display_study_program,
                'period' => $txPeriod,
                'pickup_periods' => [],
                'entitlement_period' => $entPeriod,
                'student_level_raw' => $levelRaw,
                'student_level_label' => $tx->student_level_label,
                'is_backlog_claim' => (bool) $tx->is_backlog_claim,
                'pickup_times' => [],
                'tx_statuses' => [],
                'taken_by_base_code' => [],
                'received_chunks' => [],
            ];

            if ($txPeriod !== '-' && ! in_array($txPeriod, $groupedTxs[$groupKey]['pickup_periods'], true)) {
                $groupedTxs[$groupKey]['pickup_periods'][] = $txPeriod;
            }
            $groupedTxs[$groupKey]['period'] = implode(', ', $groupedTxs[$groupKey]['pickup_periods']) ?: $txPeriod;

            if ($tx->pickup_time) {
                $groupedTxs[$groupKey]['pickup_times'][] = $tx->pickup_time;
            }
            $groupedTxs[$groupKey]['tx_statuses'][] = $tx->status;
            $groupedTxs[$groupKey]['is_backlog_claim'] = $groupedTxs[$groupKey]['is_backlog_claim'] || (bool) $tx->is_backlog_claim;

            foreach ($tx->items as $di) {
                $item = $di->item;
                $name = $item?->name ?? 'Item';
                $size = $di->actual_size ?: $di->expected_size ?: '-';
                $baseCode = $item?->base_code ?: ($item?->code ?: ('item_'.$di->item_id));
                $qty = (int) $di->quantity;

                $groupedTxs[$groupKey]['taken_by_base_code'][$baseCode] = ($groupedTxs[$groupKey]['taken_by_base_code'][$baseCode] ?? 0) + $qty;

                $chunkKey = $baseCode.'|'.$size;
                if (! isset($groupedTxs[$groupKey]['received_chunks'][$chunkKey])) {
                    $groupedTxs[$groupKey]['received_chunks'][$chunkKey] = [
                        'name' => $name,
                        'code' => $baseCode,
                        'size' => $size,
                        'qty' => 0,
                    ];
                }
                $groupedTxs[$groupKey]['received_chunks'][$chunkKey]['qty'] += $qty;
            }
        }

        $rows = collect();

        foreach ($groupedTxs as $group) {
            $student = $group['student'];
            $studentStatus = 'Aktif';
            if ($student?->trashed()) {
                $studentStatus = 'Dihapus / DO';
            } elseif ($student && $student->status !== 'active') {
                $studentStatus = $student->status_label;
            }

            $latestPickup = collect($group['pickup_times'])->sortDesc()->first();
            $receivedList = array_values($group['received_chunks']);
            $itemsSummary = collect($receivedList)
                ->map(fn (array $chunk): string => "{$chunk['name']} ({$chunk['size']}) ×{$chunk['qty']}")
                ->implode(', ');

            $targetLevel = $group['student_level_raw'] ?: $student?->student_level;
            $eligRecord = $student
                ? ($student->eligibilities->first(
                    fn ($e) => $e->period === $group['entitlement_period']
                        && ($e->student_level === $targetLevel || $e->student_level === null)
                ) ?? $student->eligibilities->firstWhere('period', $group['entitlement_period']))
                : null;
            $targetLevel = $group['student_level_raw'] ?: $eligRecord?->student_level ?: $student?->student_level;
            $probeStudent = $student;
            if ($student && $targetLevel) {
                $hist = $student->semesterHistories
                    ->first(fn ($h) => $h->student_level === $targetLevel && $h->period === $group['entitlement_period'])
                    ?? $student->semesterHistories->where('student_level', $targetLevel)->sortByDesc('id')->first();
                if ($hist && ($hist->study_program_id !== $student->study_program_id
                    || $hist->generation_id !== $student->generation_id
                    || $targetLevel !== $student->student_level)
                ) {
                    $probeStudent = $student->replicate(['entitlement_code']);
                    $probeStudent->study_program_id = $hist->study_program_id ?? $student->study_program_id;
                    $probeStudent->generation_id = $hist->generation_id ?? $student->generation_id;
                    $probeStudent->student_level = $targetLevel;
                    $probeStudent->setRelation('studyProgram', $hist->studyProgram ?? $student->studyProgram);
                    $probeStudent->entitlement_code = $hist->entitlement_code ?: Student::generateEntitlementCode($probeStudent);
                }
            }
            $entitlement = $probeStudent
                ? $entitlementService->resolveFromPreloaded($preloadedEntitlements, $probeStudent, $targetLevel)
                : null;

            $comparison = $this->compareStudentEntitlementVsReceived(
                $student,
                $entitlement,
                $group['taken_by_base_code'],
                $receivedList
            );

            $hasPartialTx = in_array('partial', $group['tx_statuses'], true);
            if ($comparison['entitled_total_qty'] > 0 && $comparison['missing_total_qty'] > 0) {
                $statusKey = 'partial';
                $statusLabel = 'Sebagian';
                $statusType = 'warning';
            } elseif ($hasPartialTx && $comparison['entitled_total_qty'] === 0) {
                $statusKey = 'partial';
                $statusLabel = 'Sebagian';
                $statusType = 'warning';
            } else {
                $statusKey = 'completed';
                $statusLabel = 'Sudah Ambil';
                $statusType = 'success';
            }

            $rows->push([
                'student_id' => $student?->id,
                'student_can_view' => $student !== null && ! $student->trashed(),
                'nim' => $group['nim'],
                'name' => $group['name'],
                'student_status' => $studentStatus,
                'study_program_name' => $group['study_program_name'],
                'period' => $group['period'],
                'entitlement_period' => $group['entitlement_period'],
                'student_level_label' => $group['student_level_label'],
                'pickup_time' => $latestPickup?->format('d/m/Y H:i') ?? '-',
                'items_summary' => $itemsSummary ?: '-',
                'entitled_items' => $comparison['entitled_items'],
                'entitled_summary' => $comparison['entitled_summary'],
                'received_items' => $receivedList,
                'received_summary' => $itemsSummary ?: '-',
                'missing_items' => $comparison['missing_items'],
                'missing_summary' => $comparison['missing_summary'],
                'entitled_total_qty' => $comparison['entitled_total_qty'],
                'taken_total_qty' => $comparison['taken_total_qty'],
                'missing_total_qty' => $comparison['missing_total_qty'],
                'completion_percent' => $comparison['completion_percent'],
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'status_type' => $statusType,
                'is_backlog_claim' => $group['is_backlog_claim'],
            ]);
        }

        // 2. Append Eligible students who have NOT picked up yet for this period
        $eligibleRecords = EligibilityRecord::query()
            ->with(['student' => fn ($q) => $q->withTrashed()->with(['studyProgram.faculty', 'semesterHistories.studyProgram.faculty'])])
            ->where('is_eligible', true)
            ->when(filled($period), fn ($q) => $q->where('period', $period))
            ->whereHas('student', function ($q) use ($studyProgramId, $generationId) {
                $q->whereNull('deleted_at')
                    ->where('status', 'active')
                    ->when($studyProgramId, fn ($sq) => $sq->where('study_program_id', $studyProgramId))
                    ->when($generationId, fn ($sq) => $sq->where('generation_id', $generationId));
            })
            ->get();

        foreach ($eligibleRecords as $rec) {
            $student = $rec->student;
            if (! $student) {
                continue;
            }

            $lvl = $rec->student_level ?: (
                $student->semesterHistories->where('period', $rec->period)->sortByDesc('id')->first()?->student_level
                ?? $student->student_level
            );
            $exactKey = $student->id.'|'.$rec->period.'|'.(string) ($lvl ?? '');
            $untaggedKey = $student->id.'|'.$rec->period.'|';
            $legacyKey = $student->id.'|'.$rec->period;
            if (isset($receivedStudentKeys[$exactKey]) || isset($receivedStudentKeys[$untaggedKey]) || isset($receivedStudentKeys[$legacyKey])) {
                continue;
            }

            $levelLabel = preg_match('/^Y(\d+)S(\d+)$/i', (string) $lvl, $m)
                ? 'Year '.$m[1].' Sem '.$m[2]
                : (string) ($lvl ?? '-');

            $probeStudent = $student;
            if ($lvl) {
                $hist = $student->semesterHistories
                    ->first(fn ($h) => $h->student_level === $lvl && $h->period === $rec->period)
                    ?? $student->semesterHistories->where('student_level', $lvl)->sortByDesc('id')->first();
                if ($hist && ($hist->study_program_id !== $student->study_program_id
                    || $hist->generation_id !== $student->generation_id
                    || $lvl !== $student->student_level)
                ) {
                    $probeStudent = $student->replicate(['entitlement_code']);
                    $probeStudent->study_program_id = $hist->study_program_id ?? $student->study_program_id;
                    $probeStudent->generation_id = $hist->generation_id ?? $student->generation_id;
                    $probeStudent->student_level = $lvl;
                    $probeStudent->setRelation('studyProgram', $hist->studyProgram ?? $student->studyProgram);
                    $probeStudent->entitlement_code = $hist->entitlement_code ?: Student::generateEntitlementCode($probeStudent);
                }
            }

            $entitlement = $entitlementService->resolveFromPreloaded($preloadedEntitlements, $probeStudent, $lvl);
            $comparison = $this->compareStudentEntitlementVsReceived($student, $entitlement, [], []);

            $rows->push([
                'student_id' => $student->id,
                'student_can_view' => ! $student->trashed(),
                'nim' => $student->nim,
                'name' => $student->name,
                'student_status' => $student->status_label,
                'study_program_name' => $student->studyProgram?->name ?? '-',
                'period' => $rec->period,
                'entitlement_period' => $rec->period,
                'student_level_label' => $levelLabel,
                'pickup_time' => '-',
                'items_summary' => 'Belum mengambil seragam',
                'entitled_items' => $comparison['entitled_items'],
                'entitled_summary' => $comparison['entitled_summary'],
                'received_items' => [],
                'received_summary' => '-',
                'missing_items' => $comparison['missing_items'],
                'missing_summary' => $comparison['missing_summary'],
                'entitled_total_qty' => $comparison['entitled_total_qty'],
                'taken_total_qty' => 0,
                'missing_total_qty' => $comparison['missing_total_qty'],
                'completion_percent' => 0,
                'status_key' => 'unclaimed',
                'status_label' => 'Belum Ambil',
                'status_type' => 'danger',
                'is_backlog_claim' => false,
            ]);
        }

        if (filled($search)) {
            $needle = mb_strtolower(trim((string) $search));
            $rows = $rows->filter(function (array $row) use ($needle): bool {
                return str_contains(mb_strtolower((string) $row['nim']), $needle)
                    || str_contains(mb_strtolower((string) $row['name']), $needle);
            });
        }

        if (filled($pickupStatus)) {
            $rows = $rows->filter(function (array $row) use ($pickupStatus): bool {
                return match ($pickupStatus) {
                    'completed' => $row['status_key'] === 'completed',
                    'partial' => $row['status_key'] === 'partial',
                    'unclaimed' => $row['status_key'] === 'unclaimed',
                    'incomplete' => in_array($row['status_key'], ['partial', 'unclaimed'], true),
                    default => true,
                };
            });
        }

        return $rows->values();
    }

    /**
     * Compare entitled items against received quantities per base_code for a student.
     *
     * @param  array<string, int>  $takenByBaseCode
     * @param  array<int, array{name: string, code: string, size: string, qty: int}>  $receivedList
     * @return array{
     *     entitled_items: list<array{name: string, code: string, qty: int, taken_qty: int, remaining_qty: int}>,
     *     missing_items: list<array{name: string, code: string, remaining_qty: int, entitled_qty: int}>,
     *     entitled_summary: string,
     *     missing_summary: string,
     *     entitled_total_qty: int,
     *     taken_total_qty: int,
     *     missing_total_qty: int,
     *     completion_percent: int
     * }
     */
    private function compareStudentEntitlementVsReceived(
        ?Student $student,
        ?Entitlement $entitlement,
        array $takenByBaseCode,
        array $receivedList
    ): array {
        $entitledItems = [];
        $missingItems = [];
        $entitledTotalQty = 0;
        $takenForEntitlementQty = 0;
        $missingTotalQty = 0;

        if ($entitlement && $entitlement->items->isNotEmpty()) {
            foreach ($entitlement->items as $entItem) {
                $item = $entItem->item;
                if (! $item) {
                    continue;
                }

                if ($student && $student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                    continue;
                }

                $baseCode = $item->base_code ?: $item->code;
                $entQty = (int) $entItem->quantity;
                $takenQty = (int) ($takenByBaseCode[$baseCode] ?? 0);
                $remainingQty = max(0, $entQty - $takenQty);

                $entitledItems[] = [
                    'name' => $item->name,
                    'code' => $baseCode,
                    'qty' => $entQty,
                    'taken_qty' => $takenQty,
                    'remaining_qty' => $remainingQty,
                ];

                if ($remainingQty > 0) {
                    $missingItems[] = [
                        'name' => $item->name,
                        'code' => $baseCode,
                        'remaining_qty' => $remainingQty,
                        'entitled_qty' => $entQty,
                    ];
                }

                $entitledTotalQty += $entQty;
                $takenForEntitlementQty += min($entQty, $takenQty);
                $missingTotalQty += $remainingQty;
            }
        }

        $rawTakenQty = array_sum($takenByBaseCode);
        $effectiveTakenQty = $entitledTotalQty > 0 ? $takenForEntitlementQty : $rawTakenQty;

        $entitledSummary = $entitledItems !== []
            ? collect($entitledItems)->map(fn (array $row): string => "{$row['name']} ×{$row['qty']}")->implode(', ')
            : 'Belum ada master entitlement';

        if ($entitledItems === []) {
            $missingSummary = $receivedList === [] ? 'Belum ada master entitlement' : '-';
        } elseif ($missingItems === []) {
            $missingSummary = 'Semua Lengkap';
        } else {
            $missingSummary = collect($missingItems)->map(fn (array $row): string => "{$row['name']} ×{$row['remaining_qty']}")->implode(', ');
        }

        $completionPercent = $entitledTotalQty > 0
            ? (int) min(100, round(($takenForEntitlementQty / $entitledTotalQty) * 100))
            : ($receivedList !== [] ? 100 : 0);

        return [
            'entitled_items' => $entitledItems,
            'missing_items' => $missingItems,
            'entitled_summary' => $entitledSummary,
            'missing_summary' => $missingSummary,
            'entitled_total_qty' => $entitledTotalQty,
            'taken_total_qty' => $effectiveTakenQty,
            'missing_total_qty' => $missingTotalQty,
            'completion_percent' => $completionPercent,
        ];
    }
}
