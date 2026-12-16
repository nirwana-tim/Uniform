<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DistributionSchedule;
use App\Models\DistributionTransaction;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemPrice;
use App\Models\StockBalance;
use App\Models\Student;
use App\Models\User;
use App\Services\DistributionService;
use App\Services\Master\StudentService;
use App\Services\StudentSizeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ScanController extends Controller
{
    public function __construct(
        private readonly DistributionService $distributionService,
        private readonly StudentSizeService $studentSizeService,
        private readonly StudentService $studentService,
    ) {}

    public function index(): View
    {
        $activeSchedule = DistributionSchedule::activeNow()->first();

        $staff = auth()->user();

        $todayCount = DistributionTransaction::whereDate('created_at', today())
            ->where(function ($q) {
                $q->whereNull('schedule_id')
                    ->orWhereHas('schedule', fn ($sq) => $sq->where('is_active', true));
            })
            ->whereIn('status', ['completed', 'partial'])
            ->count();

        return view('distribution.scan', compact('activeSchedule', 'staff', 'todayCount'));
    }

    public function search(Request $request): View|RedirectResponse|JsonResponse
    {
        $request->validate([
            'query' => 'required|string|max:100',
        ]);

        $student = $this->distributionService->findStudent($request->input('query'));

        $hasActiveSchedule = $student
            ? DistributionSchedule::activeNow()->forStudentIncludingHistory($student)->exists()
            : false;
        $hasBacklogClaims = $student
            ? $this->distributionService->getPendingBacklogClaims($student)->isNotEmpty()
            : false;

        if ($request->ajax() || $request->wantsJson()) {
            if (! $student) {
                return response()->json([
                    'found' => false,
                    'message' => 'Mahasiswa tidak ditemukan.',
                ]);
            }

            if ($hasActiveSchedule || $hasBacklogClaims) {
                return response()->json([
                    'found' => true,
                    'redirect' => route('distribution.scan.student', $student->nim),
                ]);
            }

            return response()->json([
                'found' => true,
                'needs_schedule_selection' => true,
                'redirect' => route('distribution.scan.select-schedule', $student->nim),
            ]);
        }

        if (! $student) {
            return back()->withErrors(['query' => 'Mahasiswa tidak ditemukan. Pastikan NIM valid.']);
        }

        if (! $hasActiveSchedule && ! $hasBacklogClaims) {
            return redirect()->route('distribution.scan.select-schedule', $student->nim);
        }

        return $this->showDistribution($student);
    }

    public function searchByQuery(Request $request): RedirectResponse
    {
        $nim = $request->query('query');
        if (is_string($nim) && trim($nim) !== '' && mb_strlen($nim) <= 100 && ! str_contains($nim, '/')) {
            return redirect()->route('distribution.scan.student', trim($nim));
        }

        return redirect()->route('distribution.scan.index');
    }

    public function showByNim(Request $request, string $nim): View|RedirectResponse
    {
        $student = $this->distributionService->findStudent($nim);

        if (! $student) {
            return redirect()->route('distribution.scan.index')
                ->with('error', 'Mahasiswa dengan NIM '.$nim.' tidak ditemukan.');
        }

        $scheduleId = $request->query('schedule_id');
        $scheduleId = is_string($scheduleId) && $scheduleId !== '' ? $scheduleId : null;

        return $this->showDistribution($student, $scheduleId);
    }

    public function selectSchedule(string $nim): View|RedirectResponse
    {
        $student = $this->distributionService->findStudent($nim);

        if (! $student) {
            return redirect()->route('distribution.scan.index')
                ->with('error', 'Mahasiswa dengan NIM '.$nim.' tidak ditemukan.');
        }

        $backlogClaims = $this->distributionService->getPendingBacklogClaims($student);
        $backlogScheduleIds = $backlogClaims
            ->pluck('schedule.id')
            ->filter()
            ->unique()
            ->values();

        $expiredSchedules = DistributionSchedule::where('date', '<=', today())
            ->where(function ($q) use ($student, $backlogScheduleIds) {
                $q->where(function ($sub) use ($student) {
                    $sub->where('is_active', true)
                        ->forStudentIncludingHistory($student);
                });
                if ($backlogScheduleIds->isNotEmpty()) {
                    $q->orWhereIn('id', $backlogScheduleIds);
                }
            })
            ->orderBy('date', 'desc')
            ->get();

        $takenTransactionsBySchedule = $expiredSchedules->isEmpty()
            ? collect()
            : DistributionTransaction::whereIn('schedule_id', $expiredSchedules->pluck('id'))
                ->where('student_id', $student->id)
                ->whereIn('status', ['completed', 'partial'])
                ->get(['schedule_id', 'is_backlog_claim', 'student_level_at_distribution'])
                ->groupBy('schedule_id');

        $expiredSchedules->each(function ($schedule) use ($takenTransactionsBySchedule) {
            $txs = $takenTransactionsBySchedule->get($schedule->id, collect());
            $schedule->student_has_taken = $txs->contains(function ($tx) use ($schedule): bool {
                if (! $tx->is_backlog_claim) {
                    return true;
                }

                return filled($schedule->student_level)
                    && $tx->student_level_at_distribution === $schedule->student_level;
            });
        });

        return view('distribution.select-schedule', compact('student', 'expiredSchedules', 'backlogClaims'));
    }

    public function process(Request $request): RedirectResponse
    {
        $rawItems = $request->input('items', []);
        // Filter out items that are not checked (they won't have item_id submitted)
        $items = is_array($rawItems)
            ? array_filter($rawItems, fn ($item): bool => is_array($item) && ! empty($item['item_id']))
            : [];
        $request->merge(['items' => $items]);

        $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'schedule_id' => 'nullable|integer|exists:distribution_schedules,id|required_without_all:claim_period,claim_level',
            'claim_period' => 'nullable|string|max:50',
            'claim_level' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|exists:items,id',
            'items.*.base_code' => 'nullable|string|max:50',
            'items.*.actual_size' => 'required|string|max:10',
            'items.*.expected_size' => 'nullable|string|max:10',
            'items.*.quantity' => 'required|integer|min:1',
        ], [
            'schedule_id.required_without_all' => 'Jadwal distribusi wajib dipilih untuk pengambilan reguler.',
            'items.required' => 'Pilih minimal satu barang yang akan didistribusikan.',
            'items.min' => 'Pilih minimal satu barang yang akan didistribusikan.',
        ]);

        /** @var Student $student */
        $student = Student::with(['studyProgram', 'generation'])->findOrFail($request->input('student_id'));
        $schedule = $request->filled('schedule_id')
            ? DistributionSchedule::findOrFail($request->input('schedule_id'))
            : null;
        $staff = auth()->user();
        abort_unless($staff instanceof User, 403);

        try {
            $transaction = $this->distributionService->processDistribution(
                $student,
                $schedule,
                $staff,
                $request->input('items'),
                $request->input('notes'),
                $request->input('claim_period'),
                $request->input('claim_level')
            );
        } catch (QueryException $e) {
            report($e);

            return redirect()->route('distribution.scan.index')
                ->with('error', 'Terjadi kesalahan basis data saat mencatat distribusi.');
        } catch (\DomainException|\RuntimeException|\InvalidArgumentException $e) {
            return redirect()->route('distribution.scan.index')
                ->with('error', 'Distribusi gagal: '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('distribution.scan.index')
                ->with('error', 'Terjadi kesalahan tak terduga saat mencatat distribusi. Silakan coba lagi.');
        }

        return redirect()->route('distribution.scan.index')
            ->with('success', "Distribusi berhasil dicatat untuk {$student->nim} - {$student->name}.");
    }

    private function showDistribution(Student $student, ?string $scheduleId = null): View
    {
        $student->loadMissing(['studyProgram.faculty', 'generation', 'semesterHistories.studyProgram.faculty']);

        $availableActiveSchedules = DistributionSchedule::activeNow()
            ->forStudentIncludingHistory($student)
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        if ($scheduleId) {
            $activeSchedule = DistributionSchedule::query()->find($scheduleId);
        } else {
            $activeSchedule = $availableActiveSchedules->first();
        }

        if (! $activeSchedule instanceof DistributionSchedule) {
            $activeSchedule = null;
        }

        $isHistoricalSchedule = $activeSchedule instanceof DistributionSchedule && (
            ! $activeSchedule->is_active
            || ($activeSchedule->date && $activeSchedule->date->lt(today()))
            || (filled($activeSchedule->student_level) && $activeSchedule->student_level !== $student->student_level)
        );

        $entitlement = null;
        $scheduleItems = collect();
        $variantOptions = [];
        $eligibility = null;

        if ($activeSchedule) {
            $scheduleTargetLevel = $activeSchedule->student_level ?? $student->student_level;
            $historyMatch = $student->semesterHistories
                ->where('student_level', $scheduleTargetLevel)
                ->sortByDesc('id')
                ->first();
            $entitlementStudent = $student;
            if ($historyMatch && ($historyMatch->study_program_id !== $student->study_program_id
                || $historyMatch->generation_id !== $student->generation_id
                || $scheduleTargetLevel !== $student->student_level)
            ) {
                $entitlementStudent = $student->replicate(['entitlement_code']);
                $entitlementStudent->study_program_id = $historyMatch->study_program_id ?? $student->study_program_id;
                $entitlementStudent->generation_id = $historyMatch->generation_id ?? $student->generation_id;
                $entitlementStudent->student_level = $scheduleTargetLevel;
                $entitlementStudent->setRelation('studyProgram', $historyMatch->studyProgram ?? $student->studyProgram);
                $entitlementStudent->entitlement_code = $historyMatch->entitlement_code ?: Student::generateEntitlementCode($entitlementStudent);
            }

            $entitlement = $this->distributionService->getEntitlementForStudent($entitlementStudent, $activeSchedule, $scheduleTargetLevel);
            $activeSchedule->load('items.item.variants', 'items.item.category');
            $scheduleItems = $activeSchedule->items->pluck('item')->filter()
                ->filter(fn ($item) => ! $item->gender || $item->gender === 'U' || ! $student->gender || $student->gender === $item->gender);
        }

        $activeLevel = $activeSchedule ? ($activeSchedule->student_level ?? $student->student_level) : null;
        $eligibility = $this->distributionService->getStudentEligibility($student, $activeSchedule?->period, $activeLevel);
        $backlogClaims = $this->distributionService->getPendingBacklogClaims($student, $activeSchedule?->period, $activeLevel);
        $semesterHistories = $this->studentService->getSemesterHistory($student);

        $backlogItems = $backlogClaims
            ->flatMap(fn (array $claim) => $claim['pending_items']->pluck('item'))
            ->filter()
            ->unique('id')
            ->values();
        $allRelevantItems = $scheduleItems->concat($backlogItems)->unique('id')->values();

        $sizeProfile = $student->activeSizeProfile;
        $studentSizes = [];
        if ($sizeProfile && $allRelevantItems->isNotEmpty()) {
            $sizeProfile->load('sizeItems');
            $sizeItemsByItemId = $sizeProfile->sizeItems->keyBy('item_id');
            $categories = ItemCategory::whereIn('id', $allRelevantItems->pluck('category_id'))
                ->pluck('code', 'id');

            foreach ($allRelevantItems as $item) {
                $baseCode = $item->base_code ?? $item->code;
                if (! $baseCode) {
                    continue;
                }

                $catCode = $categories[$item->category_id] ?? null;
                $stored = $catCode === 'UNF' ? $sizeProfile->baju_size
                    : ($catCode === 'SHO' ? $sizeProfile->sepatu_size : null);

                $sizeItem = $sizeItemsByItemId->get($item->id);

                if (empty($stored) && ! $sizeItem) {
                    continue;
                }

                if (! empty($stored)) {
                    $resolved = $this->studentSizeService->resolveSizeValue($item, $stored)
                        ?? ['code' => $stored, 'label' => $stored];
                    $studentSizes[$baseCode] = [
                        'size' => $resolved['code'],
                        'size_label' => $resolved['label'],
                        'change_count' => $sizeItem?->change_count ?? 0,
                    ];

                    continue;
                }

                $resolved = $this->studentSizeService->resolveSizeValue($item, $sizeItem->size)
                    ?? ['code' => $sizeItem->size, 'label' => $sizeItem->size];
                $studentSizes[$baseCode] = [
                    'size' => $resolved['code'],
                    'size_label' => $resolved['label'],
                    'change_count' => $sizeItem->change_count,
                ];
            }
        }

        // Poin 10: Realtime dynamic history check across ALL schedules for the same period/level.
        $targetPeriod = $activeSchedule?->period;
        $targetLevel = $activeSchedule?->student_level ?? $student->student_level;

        $distributedItems = DB::table('distribution_items')
            ->join('distribution_transactions', 'distribution_items.transaction_id', '=', 'distribution_transactions.id')
            ->join('items', 'distribution_items.item_id', '=', 'items.id')
            ->where('distribution_transactions.student_id', $student->id)
            ->whereIn('distribution_transactions.status', ['completed', 'partial'])
            ->whereNull('distribution_transactions.deleted_at')
            ->when(filled($targetPeriod) || filled($targetLevel), function ($q) use ($targetPeriod, $targetLevel, $activeSchedule) {
                $q->where(function ($scope) use ($targetPeriod, $targetLevel, $activeSchedule) {
                    if (filled($targetPeriod)) {
                        $scope->where(function ($matched) use ($targetPeriod, $targetLevel, $activeSchedule) {
                            $matched->where('distribution_transactions.entitlement_period', $targetPeriod);
                            if (filled($targetLevel)) {
                                $matched->where(function ($lv) use ($targetLevel, $activeSchedule) {
                                    $lv->where('distribution_transactions.student_level_at_distribution', $targetLevel);
                                    if ($activeSchedule) {
                                        $lv->orWhere(function ($untagged) use ($activeSchedule) {
                                            $untagged->whereNull('distribution_transactions.student_level_at_distribution')
                                                ->where('distribution_transactions.schedule_id', $activeSchedule->id);
                                        });
                                    } else {
                                        $lv->orWhereNull('distribution_transactions.student_level_at_distribution');
                                    }
                                });
                            }
                        })->orWhere(function ($legacy) use ($targetLevel, $activeSchedule) {
                            $legacy->whereNull('distribution_transactions.entitlement_period');
                            if (filled($targetLevel)) {
                                $legacy->where(function ($lv) use ($targetLevel, $activeSchedule) {
                                    $lv->where('distribution_transactions.student_level_at_distribution', $targetLevel);
                                    if ($activeSchedule) {
                                        $lv->orWhere(function ($untagged) use ($activeSchedule) {
                                            $untagged->whereNull('distribution_transactions.student_level_at_distribution')
                                                ->where('distribution_transactions.schedule_id', $activeSchedule->id);
                                        });
                                    }
                                });
                            }
                        });
                    } elseif (filled($targetLevel)) {
                        $scope->where('distribution_transactions.student_level_at_distribution', $targetLevel);
                        if ($activeSchedule) {
                            $scope->orWhere(function ($untagged) use ($activeSchedule) {
                                $untagged->whereNull('distribution_transactions.student_level_at_distribution')
                                    ->where('distribution_transactions.schedule_id', $activeSchedule->id);
                            });
                        }
                    }
                });
            })
            ->select('items.base_code', DB::raw('SUM(distribution_items.quantity) as total_qty'))
            ->whereNotNull('items.base_code')
            ->groupBy('items.base_code')
            ->pluck('total_qty', 'base_code')
            ->toArray();

        $entitledQuantities = [];
        if ($entitlement) {
            $itemIds = $entitlement->items->pluck('item_id');
            $itemBaseCodes = Item::whereIn('id', $itemIds)->pluck('base_code', 'id');
            $entitledQuantities = $entitlement->items->pluck('quantity', 'item_id')
                ->mapWithKeys(fn ($qty, $itemId) => isset($itemBaseCodes[$itemId]) ? [$itemBaseCodes[$itemId] => $qty] : [])
                ->toArray();
        }

        $stockInfo = [];
        if ($allRelevantItems->isNotEmpty()) {
            $baseCodes = $allRelevantItems->pluck('base_code')->filter()->unique()->values();
            $groupItems = Item::whereIn('base_code', $baseCodes)->with('variants')->get();
            $noBaseScheduleItems = $allRelevantItems->filter(fn ($i) => empty($i->base_code))->values();

            $balanceItems = $groupItems->concat($noBaseScheduleItems);
            $allBalances = StockBalance::whereIn('item_id', $balanceItems->pluck('id'))
                ->whereIn('variant_id', $balanceItems->flatMap->variants->pluck('id'))
                ->get()
                ->keyBy(fn ($b) => $b->item_id.'-'.$b->variant_id);

            foreach ($groupItems as $item) {
                $baseCode = $item->base_code;
                if (! $baseCode) {
                    continue;
                }
                foreach ($item->variants as $variant) {
                    $balance = $allBalances[$item->id.'-'.$variant->id] ?? null;
                    $stockInfo[$baseCode][$variant->size] = ($stockInfo[$baseCode][$variant->size] ?? 0)
                        + ($balance ? $balance->quantity : 0);
                }
            }

            foreach ($noBaseScheduleItems as $item) {
                $code = $item->code;
                if (! $code) {
                    continue;
                }
                foreach ($item->variants as $variant) {
                    $balance = $allBalances[$item->id.'-'.$variant->id] ?? null;
                    $stockInfo[$code][$variant->size] = ($stockInfo[$code][$variant->size] ?? 0)
                        + ($balance ? $balance->quantity : 0);
                }
            }
        }

        // Fallback ukuran harapan untuk item yang belum memiliki ukuran mahasiswa
        // (mis. kategori selain UNF/SHO seperti ALM) agar stok tetap terbaca.
        if ($allRelevantItems->isNotEmpty()) {
            foreach ($allRelevantItems as $item) {
                $baseCode = $item->base_code ?? $item->code;
                if (! $baseCode || isset($studentSizes[$baseCode])) {
                    continue;
                }

                $variants = $item->variants;
                if ($variants->isEmpty()) {
                    continue;
                }

                $candidate = null;
                if ($sizeProfile?->baju_size) {
                    $resolved = $this->studentSizeService->resolveSizeValue($item, $sizeProfile->baju_size);
                    if ($resolved && $variants->contains('size', $resolved['code'])) {
                        $candidate = $resolved;
                    }
                }

                if (! $candidate && $sizeProfile?->sepatu_size) {
                    $resolved = $this->studentSizeService->resolveSizeValue($item, $sizeProfile->sepatu_size);
                    if ($resolved && $variants->contains('size', $resolved['code'])) {
                        $candidate = $resolved;
                    }
                }

                if (! $candidate) {
                    $stocked = collect($stockInfo[$baseCode] ?? []);
                    $size = $stocked->isNotEmpty()
                        ? $stocked->sort()->reverse()->keys()->first()
                        : $variants->first()->size;
                    $candidate = [
                        'code' => $size,
                        'label' => $variants->firstWhere('size', $size)?->size_label ?? $size,
                    ];
                }

                $studentSizes[$baseCode] = [
                    'size' => $candidate['code'],
                    'size_label' => $candidate['label'],
                    'change_count' => 0,
                ];
            }
        }

        $itemPrices = [];
        $itemIds = $allRelevantItems->pluck('id');
        if ($itemIds->isNotEmpty()) {
            $effectiveDate = now()->toDateString();
            $allPrices = ItemPrice::whereIn('item_id', $itemIds)
                ->where('effective_date', '<=', $effectiveDate)
                ->orderBy('effective_date', 'desc')
                ->orderBy('id', 'desc')
                ->get()
                ->groupBy('item_id')
                ->map(fn ($prices) => $prices->first()->selling_price);
            foreach ($allRelevantItems as $item) {
                $itemPrices[$item->id] = $allPrices[$item->id] ?? $item->selling_price ?? 0;
            }
        }

        $baseCodes = $allRelevantItems->pluck('base_code')->filter()->unique();
        $preloadedGroupVariants = Item::whereIn('base_code', $baseCodes)
            ->with('variants')
            ->get()
            ->groupBy('base_code');
        foreach ($allRelevantItems as $item) {
            $baseCode = $item->base_code ?? $item->code;
            if (isset($variantOptions[$baseCode])) {
                continue;
            }
            if ($item->base_code) {
                $group = $preloadedGroupVariants->get($item->base_code, collect());
                $variantOptions[$baseCode] = $group->flatMap->variants;
            } else {
                $variantOptions[$baseCode] = $item->variants;
            }
        }

        return view('distribution.distribution', compact(
            'student',
            'activeSchedule',
            'availableActiveSchedules',
            'isHistoricalSchedule',
            'entitlement',
            'scheduleItems',
            'studentSizes',
            'variantOptions',
            'stockInfo',
            'eligibility',
            'backlogClaims',
            'semesterHistories',
            'distributedItems',
            'entitledQuantities',
            'itemPrices'
        ));
    }
}
