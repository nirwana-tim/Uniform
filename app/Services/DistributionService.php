<?php

namespace App\Services;

use App\Models\DistributionItem;
use App\Models\DistributionSchedule;
use App\Models\DistributionTransaction;
use App\Models\EligibilityRecord;
use App\Models\Entitlement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemPrice;
use App\Models\ItemVariant;
use App\Models\StockBalance;
use App\Models\Student;
use App\Models\StudentSizeHistory;
use App\Models\StudentSizeItem;
use App\Models\User;
use App\Services\Finance\EligibilityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DistributionService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly StudentSizeService $studentSizeService,
        private readonly EntitlementService $entitlementService,
    ) {}

    public function findStudent(string $query): ?Student
    {
        return Student::with(['studyProgram', 'generation', 'studentLevel', 'activeSizeProfile'])
            ->where('nim', $query)
            ->first();
    }

    public function getStudentEligibility(Student $student, ?string $period = null, ?string $studentLevel = null): ?EligibilityRecord
    {
        if (filled($period)) {
            $query = $student->eligibilities()->where('period', $period);

            if (filled($studentLevel)) {
                $query->where(fn ($q) => $q->where('student_level', $studentLevel)->orWhereNull('student_level'))
                    ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$studentLevel]);
            }

            return $query->orderByDesc('id')->first();
        }

        return $student->eligibilityRecords()->latest('id')->first();
    }

    public function isStudentEligible(Student $student, ?string $period = null, ?string $studentLevel = null): bool
    {
        $eligibility = $this->getStudentEligibility($student, $period, $studentLevel);

        return (bool) ($eligibility && $eligibility->is_eligible);
    }

    public function getEntitlementForStudent(Student $student, ?DistributionSchedule $schedule = null, ?string $overrideLevel = null): ?Entitlement
    {
        return $this->entitlementService->getEntitlement($student, $schedule, eagerLoadItem: false, overrideLevel: $overrideLevel);
    }

    /**
     * Discover pending backlog claims from earlier eligible periods (Poin 22).
     * Even if the student is Unpaid in the current semester, any eligible past period with unfulfilled
     * items remains claimable anytime at Rp 0 extra cost to the student, regardless of schedule presence.
     *
     * @return Collection<int, array{
     *     period: string,
     *     student_level: string,
     *     schedule: DistributionSchedule|null,
     *     entitlement: Entitlement,
     *     pending_items: Collection<int, array{item: Item, base_code: string, entitled_qty: int, taken_qty: int, remaining_qty: int}>
     * }>
     */
    public function getPendingBacklogClaims(Student $student, ?string $excludePeriod = null, ?string $excludeLevel = null): Collection
    {
        $student->loadMissing(['studyProgram.faculty', 'generation', 'semesterHistories.studyProgram.faculty']);

        $eligibleRecords = $student->eligibilities()
            ->where('is_eligible', true)
            ->orderBy('id')
            ->get();

        if ($eligibleRecords->isEmpty()) {
            return collect();
        }

        // Fix E3: Do not discard 'default' eligibility records if they belong to a different level
        // than existing named-period records (e.g. legacy Y1S1 Paid record alongside Y2S1 named period).
        $namedLevels = $eligibleRecords
            ->filter(fn (EligibilityRecord $rec): bool => $rec->period !== 'default')
            ->map(function (EligibilityRecord $rec) use ($student): string {
                return $this->resolveHistoricalProfileForRecord($student, $rec->period, $rec->student_level)['level'];
            })
            ->unique()
            ->flip();
        $claims = collect();
        $preloadedEntitlements = $this->entitlementService->preloadActiveEntitlements(['items.item.variants']);

        $allTakenRows = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->where('dt.student_id', $student->id)
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->whereNotNull('i.base_code')
            ->get([
                'dt.entitlement_period',
                'dt.student_level_at_distribution',
                'dt.schedule_id',
                'i.base_code',
                'di.quantity',
            ]);

        foreach ($eligibleRecords as $record) {
            $historicalProfile = $this->resolveHistoricalProfileForRecord(
                $student,
                $record->period,
                $record->student_level
            );
            $originLevel = $historicalProfile['level'];
            $probeStudent = $historicalProfile['probe'];

            if ($record->period === 'default' && $namedLevels->has($originLevel)) {
                continue;
            }

            if ($excludePeriod !== null && $record->period === $excludePeriod) {
                if ($excludeLevel === null || $excludeLevel === $originLevel) {
                    continue;
                }
            }

            $entitlement = $this->entitlementService->resolveFromPreloaded($preloadedEntitlements, $probeStudent, $originLevel);

            if (! $entitlement || $entitlement->items->isEmpty()) {
                continue;
            }

            $takenByBaseCode = $allTakenRows
                ->filter(function ($row) use ($record, $originLevel, $student): bool {
                    if (filled($row->entitlement_period)) {
                        if ($row->entitlement_period !== $record->period) {
                            return false;
                        }

                        if (filled($row->student_level_at_distribution)) {
                            return $row->student_level_at_distribution === $originLevel;
                        }

                        return $originLevel === $student->student_level;
                    }

                    return $row->student_level_at_distribution === $originLevel;
                })
                ->groupBy('base_code')
                ->map(fn (Collection $group): int => (int) $group->sum('quantity'));

            $pendingItems = collect();

            foreach ($entitlement->items as $entItem) {
                $item = $entItem->item;
                if (! $item) {
                    continue;
                }

                if ($student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                    continue;
                }

                $baseCode = $item->base_code ?? $item->code;
                $entitledQty = (int) $entItem->quantity;
                $takenQty = (int) ($takenByBaseCode[$baseCode] ?? 0);
                $remainingQty = max(0, $entitledQty - $takenQty);

                if ($remainingQty > 0) {
                    $pendingItems->push([
                        'item' => $item,
                        'base_code' => $baseCode,
                        'entitled_qty' => $entitledQty,
                        'taken_qty' => $takenQty,
                        'remaining_qty' => $remainingQty,
                    ]);
                }
            }

            if ($pendingItems->isEmpty()) {
                continue;
            }

            $facultyIds = array_values(array_unique(array_filter([
                $probeStudent->studyProgram?->faculty_id,
                $student->studyProgram?->faculty_id,
            ])));
            $prodiIds = array_values(array_unique(array_filter([
                $probeStudent->study_program_id,
                $student->study_program_id,
            ])));
            $generationIds = array_values(array_unique(array_filter([
                $probeStudent->generation_id,
                $student->generation_id,
            ])));

            // Find the missed schedule from that origin period (if any; optional for backlog claim).
            $missedSchedule = DistributionSchedule::query()
                ->where('period', $record->period)
                ->where('date', '<=', today())
                ->where(fn ($q) => $q->whereNull('student_level')->orWhere('student_level', $originLevel))
                ->where(fn ($q) => $q->whereNull('faculty_id')->orWhereIn('faculty_id', $facultyIds ?: [0]))
                ->where(fn ($q) => $q->whereNull('study_program_id')->orWhereIn('study_program_id', $prodiIds ?: [0]))
                ->where(fn ($q) => $q->whereNull('generation_id')->orWhereIn('generation_id', $generationIds ?: [0]))
                ->orderByDesc('date')
                ->first();

            if (! $missedSchedule) {
                $missedSchedule = DistributionSchedule::query()
                    ->whereNull('period')
                    ->where('date', '<=', today())
                    ->where(fn ($q) => $q->whereNull('student_level')->orWhere('student_level', $originLevel))
                    ->where(fn ($q) => $q->whereNull('faculty_id')->orWhereIn('faculty_id', $facultyIds ?: [0]))
                    ->where(fn ($q) => $q->whereNull('study_program_id')->orWhereIn('study_program_id', $prodiIds ?: [0]))
                    ->where(fn ($q) => $q->whereNull('generation_id')->orWhereIn('generation_id', $generationIds ?: [0]))
                    ->orderByDesc('date')
                    ->first();
            }

            $claims->push([
                'period' => $record->period,
                'student_level' => $originLevel,
                'schedule' => $missedSchedule,
                'entitlement' => $entitlement,
                'pending_items' => $pendingItems,
            ]);
        }

        return $claims;
    }

    /**
     * Find the specific item (by base_code + size) for distribution.
     * Returns the item with matching base_code and variant size.
     *
     * @param  array<int, int>|null  $allowedItemIds  Restrict candidates to items present in the schedule.
     */
    public function findItemByBaseCodeAndSize(string $baseCode, string $size, ?array $allowedItemIds = null): ?Item
    {
        $candidates = Item::where('base_code', $baseCode)
            ->when($allowedItemIds !== null, fn ($q) => $q->whereIn('id', $allowedItemIds))
            ->whereHas('variants', fn ($q) => $q->where('size', $size))
            ->with(['variants' => fn ($q) => $q->where('size', $size)])
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $balances = StockBalance::whereIn('item_id', $candidates->pluck('id'))
            ->whereIn('variant_id', $candidates->flatMap->variants->pluck('id'))
            ->get()
            ->keyBy(fn ($b) => $b->item_id.'-'.$b->variant_id);

        return $candidates->sortByDesc(function (Item $item) use ($balances) {
            $variant = $item->variants->first();
            if (! $variant) {
                return 0;
            }

            return $balances[$item->id.'-'.$variant->id]->quantity ?? 0;
        })->first();
    }

    public function processDistribution(
        Student $student,
        ?DistributionSchedule $schedule,
        User $staff,
        array $items,
        ?string $manualNote = null,
        ?string $claimPeriod = null,
        ?string $claimLevel = null
    ): DistributionTransaction {
        if ($items === []) {
            throw new \InvalidArgumentException('Minimal harus ada 1 item yang didistribusikan.');
        }

        if (! $schedule && ! filled($claimPeriod) && ! filled($claimLevel)) {
            throw new \InvalidArgumentException('Jadwal distribusi wajib dipilih untuk pengambilan reguler.');
        }

        return DB::transaction(function () use ($student, $schedule, $staff, $items, $manualNote, $claimPeriod, $claimLevel) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            $student->loadMissing(['studyProgram.faculty', 'generation', 'semesterHistories.studyProgram.faculty']);

            if ($student->trashed() || in_array($student->status, ['non_active', 'leave'], true)) {
                throw new \Exception('Mahasiswa berstatus Non-Aktif / Cuti / DO tidak dapat melakukan pengambilan barang baru.');
            }

            $eligibilityRecords = EligibilityRecord::where('student_id', $student->id)
                ->lockForUpdate()
                ->get();

            $targetPeriod = filled($claimPeriod) ? trim((string) $claimPeriod) : $schedule?->period;
            $requestedLevel = filled($claimLevel) ? trim((string) $claimLevel) : null;

            $eligibility = null;
            if (filled($targetPeriod)) {
                if ($requestedLevel !== null) {
                    $eligibility = $eligibilityRecords->first(
                        fn (EligibilityRecord $rec): bool => $rec->period === $targetPeriod && $rec->student_level === $requestedLevel
                    ) ?? $eligibilityRecords->first(
                        fn (EligibilityRecord $rec): bool => $rec->period === $targetPeriod && $rec->student_level === null
                    );
                } else {
                    $scheduleLevel = $schedule?->student_level ?: $student->student_level;
                    $eligibility = $eligibilityRecords->first(
                        fn (EligibilityRecord $rec): bool => $rec->period === $targetPeriod && $rec->student_level === $scheduleLevel
                    ) ?? $eligibilityRecords->first(
                        fn (EligibilityRecord $rec): bool => $rec->period === $targetPeriod && $rec->student_level === null
                    );

                    if (! $eligibility && filled($claimPeriod)) {
                        $eligibility = $eligibilityRecords
                            ->where('period', $targetPeriod)
                            ->sortByDesc('is_eligible')
                            ->sortByDesc('id')
                            ->first();
                    }
                }
            } else {
                $eligibility = $requestedLevel !== null
                    ? $eligibilityRecords->where('student_level', $requestedLevel)->sortByDesc('id')->first()
                    : $eligibilityRecords->sortByDesc('id')->first();
            }

            if (! $eligibility || ! $eligibility->is_eligible) {
                throw new \Exception('Mahasiswa ini belum memenuhi syarat distribusi pada periode ini. Status pembayaran belum lunas.');
            }

            $isBacklogClaim = ! $schedule
                || (filled($claimPeriod) && $schedule->period && $claimPeriod !== $schedule->period)
                || (filled($claimLevel) && $claimLevel !== $student->student_level)
                || ($schedule && filled($schedule->student_level) && $schedule->student_level !== $student->student_level);

            if ($schedule && ! $isBacklogClaim && ! $schedule->is_active) {
                throw new \Exception('Jadwal distribusi sudah tidak aktif. Silakan hubungi admin.');
            }

            if ($schedule && ! $isBacklogClaim && $schedule->date && Carbon::parse($schedule->date)->isFuture()) {
                throw new \Exception('Jadwal distribusi "'.$schedule->name.'" belum dimulai.');
            }

            if ($schedule && ! $isBacklogClaim) {
                $isApplicable = DistributionSchedule::whereKey($schedule->id)
                    ->forStudentIncludingHistory($student)
                    ->exists();
                if (! $isApplicable) {
                    throw new \Exception(
                        'Jadwal distribusi "'.$schedule->name.'" tidak sesuai dengan mahasiswa ini. '.
                        'Pastikan fakultas/prodi/angkatan sesuai.'
                    );
                }
            }

            $fallbackEffectiveLevel = $isBacklogClaim
                ? ($eligibility->student_level ?: $requestedLevel ?: $schedule?->student_level ?: $student->student_level)
                : ($requestedLevel ?: $schedule?->student_level ?: $student->student_level);

            $historicalProfile = $this->resolveHistoricalProfileForRecord(
                $student,
                $targetPeriod,
                $fallbackEffectiveLevel
            );
            $effectiveLevel = $historicalProfile['level'];
            $probeStudent = $historicalProfile['probe'];

            $entitlementPeriod = $targetPeriod ?: $schedule?->period;
            $pickupPeriod = $isBacklogClaim
                ? (($schedule?->period && $schedule->period !== $entitlementPeriod)
                    ? $schedule->period
                    : app(EligibilityService::class)->resolveWritePeriod())
                : $schedule->period;

            $scheduleItemIds = [];
            $scheduleAllowedItems = collect();
            if ($schedule) {
                $scheduleRows = DB::table('dist_schedule_items')
                    ->leftJoin('items', 'dist_schedule_items.item_id', '=', 'items.id')
                    ->where('dist_schedule_items.schedule_id', $schedule->id)
                    ->get(['dist_schedule_items.item_id', 'items.base_code']);

                $scheduleItemIds = $scheduleRows->pluck('item_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                $scheduleBaseCodes = $scheduleRows->pluck('base_code')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $scheduleAllowedItems = Item::with('variants')
                    ->where(function ($query) use ($scheduleItemIds, $scheduleBaseCodes) {
                        $query->whereIn('id', $scheduleItemIds);

                        if ($scheduleBaseCodes !== []) {
                            $query->orWhereIn('base_code', $scheduleBaseCodes);
                        }
                    })
                    ->get()
                    ->keyBy('id');
            }
            $submittedItemIds = array_values(array_unique(array_filter(array_map(
                fn ($row) => (int) ($row['item_id'] ?? 0),
                $items
            ))));
            $invalidItemIds = $isBacklogClaim ? [] : array_diff($submittedItemIds, $scheduleItemIds);
            if (! empty($invalidItemIds)) {
                throw new \Exception('Terdapat barang yang tidak termasuk dalam jadwal distribusi "'.$schedule?->name.'".');
            }

            $entitlement = $this->getEntitlementForStudent($probeStudent, $isBacklogClaim ? null : $schedule, $effectiveLevel);
            if ($isBacklogClaim) {
                if (! $entitlement || $entitlement->items->isEmpty()) {
                    throw new \Exception('Mahasiswa tidak memiliki hak seragam (entitlement) aktif untuk periode klaim tertunda tersebut.');
                }

                $backlogIds = $entitlement->items->pluck('item_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                $backlogBaseCodes = Item::whereIn('id', $backlogIds)->pluck('base_code')->filter()->unique()->values()->all();
                $extraItems = Item::with('variants')
                    ->where(function ($q) use ($backlogIds, $backlogBaseCodes) {
                        $q->whereIn('id', $backlogIds);
                        if ($backlogBaseCodes !== []) {
                            $q->orWhereIn('base_code', $backlogBaseCodes);
                        }
                    })
                    ->get()
                    ->keyBy('id');
                $allowedBacklogIds = $extraItems->keys()->map(fn ($id) => (int) $id)->all();
                $unauthorizedBacklogIds = array_diff($submittedItemIds, $allowedBacklogIds);
                if (! empty($unauthorizedBacklogIds)) {
                    throw new \Exception('Terdapat barang yang tidak termasuk dalam hak seragam periode klaim tertunda mahasiswa ini.');
                }
                $scheduleAllowedItems = $extraItems;
            }
            $entitlementMap = $entitlement ? $entitlement->items->keyBy('item_id') : collect();
            $entitlementByBaseCode = $entitlement
                ? $entitlement->items->mapWithKeys(function ($entitlementItem) use ($scheduleAllowedItems) {
                    $baseCode = $scheduleAllowedItems->get((int) $entitlementItem->item_id)?->base_code
                        ?? $entitlementItem->item?->base_code;

                    return $baseCode ? [$baseCode => $entitlementItem] : [];
                })->all()
                : [];

            $context = $this->preloadDistributionContext(
                $student,
                $schedule,
                $items,
                $scheduleAllowedItems,
                $entitlement,
                $entitlementPeriod,
                $effectiveLevel,
                $isBacklogClaim
            );

            $distributedByItem = $context['distributedByItem'];
            $distributedByBaseCode = $context['distributedByBaseCode'];

            $hasPendingEntitlement = false;
            if ($entitlement && $entitlement->items->isNotEmpty()) {
                foreach ($entitlement->items as $entItem) {
                    $entItemObj = $entItem->item;
                    if ($student->gender && $entItemObj && $entItemObj->gender && $entItemObj->gender !== 'U' && $student->gender !== $entItemObj->gender) {
                        continue;
                    }

                    $itemCode = $entItemObj?->base_code;
                    $taken = $itemCode
                        ? ($distributedByBaseCode[$itemCode] ?? 0)
                        : ($distributedByItem[$entItem->item_id] ?? 0);
                    if ($taken < (int) $entItem->quantity) {
                        $hasPendingEntitlement = true;
                        break;
                    }
                }
            }

            $existingTransactions = $context['existingTransactions'];

            if ($existingTransactions && ! $hasPendingEntitlement) {
                throw new \Exception('Mahasiswa ini sudah melakukan pengambilan pada jadwal "'.($schedule?->name ?? '-').'". Tidak boleh mengambil ulang.');
            }

            $transaction = DistributionTransaction::create([
                'student_id' => $student->id,
                'schedule_id' => $schedule?->id,
                'period' => $pickupPeriod,
                'entitlement_period' => $entitlementPeriod,
                'student_level_at_distribution' => $effectiveLevel,
                'student_nim_snapshot' => $student->nim,
                'student_name_snapshot' => $student->name,
                'study_program_name_snapshot' => $student->studyProgram?->name,
                'staff_id' => $staff->id,
                'status' => 'completed',
                'is_backlog_claim' => $isBacklogClaim,
                'pickup_time' => now(),
                'notes' => $manualNote,
            ]);

            $allFullyStocked = true;
            $autoNotes = [];
            $distributedInRequest = [];
            $queuedByPair = [];
            $distributionRows = [];
            $fifoRequests = [];

            foreach ($items as $index => $itemData) {
                $submittedItem = $context['submitted']->get((int) ($itemData['item_id'] ?? 0));
                $submittedBaseCode = $itemData['base_code'] ?? $submittedItem?->base_code;

                if ($submittedItem && $submittedBaseCode && $submittedItem->base_code !== $submittedBaseCode) {
                    throw new \Exception(
                        "Barang \"{$submittedItem->name}\" tidak sesuai dengan kode barang yang dikirim ({$submittedBaseCode})."
                    );
                }

                $item = $submittedBaseCode
                    ? $this->resolveItemFromContext($context, $submittedBaseCode, $itemData['actual_size'])
                    : null;
                $item ??= $submittedItem;

                if (! $item) {
                    continue;
                }

                if ($student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                    throw new \Exception(
                        "Item \"{$item->name}\" ({$item->gender}) tidak sesuai dengan gender mahasiswa ({$student->gender})."
                    );
                }

                $entitlementItem = $entitlementMap->get($item->id)
                    ?? ($entitlementByBaseCode[$item->base_code ?? ''] ?? null);
                $productKey = $item->base_code ?? (string) $item->id;
                $requestedQty = (int) ($itemData['quantity'] ?? 1);

                if ($isBacklogClaim && ! $entitlementItem) {
                    throw new \Exception(
                        "Barang \"{$item->name}\" tidak termasuk dalam hak distribusi periode klaim tertunda."
                    );
                }

                if ($entitlementItem) {
                    $alreadyDistributed = (int) ($item->base_code
                            ? ($distributedByBaseCode[$item->base_code] ?? 0)
                            : ($distributedByItem[$item->id] ?? 0))
                        + (int) ($distributedInRequest[$productKey] ?? 0);
                    $remaining = (int) $entitlementItem->quantity - $alreadyDistributed;

                    if ($remaining <= 0) {
                        throw new \Exception(
                            "Hak barang {$item->name} untuk mahasiswa ini sudah terpenuhi."
                        );
                    }

                    if ($requestedQty > $remaining) {
                        throw new \Exception(
                            "Jumlah {$item->name} melebihi hak distribusi ({$requestedQty} diminta, sisa hak {$remaining})."
                        );
                    }
                }

                $variant = $item->variants->firstWhere('size', $itemData['actual_size']);

                $quantity = (int) ($itemData['quantity'] ?? 1);
                $deductedQty = 0;

                if (! $variant) {
                    $allFullyStocked = false;
                    $autoNotes[] = "Stok {$item->name} (Ukuran {$itemData['actual_size']}) tidak tersedia";
                } else {
                    $pairKey = $item->id.'-'.$variant->id;
                    $rawBalance = (int) ($context['balances']->get($pairKey)?->quantity ?? 0);
                    $availableStock = max(0, $rawBalance - ($queuedByPair[$pairKey] ?? 0));
                    $deductedQty = min($quantity, $availableStock);

                    if ($availableStock < $quantity) {
                        $allFullyStocked = false;
                        $shortage = $quantity - $availableStock;
                        $autoNotes[] = "Stok {$item->name} (Ukuran {$variant->size}) habis/kurang (kurang {$shortage} pcs)";
                    }

                    if ($deductedQty > 0) {
                        $queuedByPair[$pairKey] = ($queuedByPair[$pairKey] ?? 0) + $deductedQty;
                        $fifoRequests[$index] = [
                            'item_id' => $item->id,
                            'variant_id' => $variant->id,
                            'quantity' => $deductedQty,
                        ];
                    }
                }

                $effectiveQty = $variant ? $deductedQty : 0;

                if ($entitlementItem) {
                    $distributedInRequest[$productKey] = ($distributedInRequest[$productKey] ?? 0) + $effectiveQty;
                }

                // Poin 19 & Poin 22: Freeze active selling price at physical pickup time (never overwrite history).
                $sellingPrice = $context['prices']->get($item->id)
                    ?? (float) $item->selling_price;

                if ($effectiveQty > 0) {
                    $distributionRows[$index] = [
                        'transaction_id' => $transaction->id,
                        'item_id' => $item->id,
                        'variant_id' => $variant?->id,
                        'expected_size' => $itemData['expected_size'] ?? $itemData['actual_size'],
                        'actual_size' => $itemData['actual_size'],
                        'quantity' => $effectiveQty,
                        'hpp' => 0,
                        'unit_price' => $sellingPrice,
                        'selling_price_at_distribution' => $sellingPrice,
                    ];

                    $oldSize = $itemData['old_size'] ?? $itemData['expected_size'] ?? null;
                    if ($oldSize && $oldSize !== $itemData['actual_size'] && $oldSize !== '-') {
                        $this->logSizeChange($student, $item, $oldSize, $itemData['actual_size'], $staff);
                    }
                }
            }

            if ($distributionRows === []) {
                throw new \Exception(implode(' | ', $autoNotes) ?: 'Stok barang yang dipilih tidak mencukupi.');
            }

            if ($fifoRequests !== []) {
                $fifoResults = $this->stockService->deductStockFifos(
                    array_values($fifoRequests),
                    DistributionTransaction::class,
                    $transaction->id,
                    "Distribusi ke {$student->nim}",
                    $context['balances'],
                    false
                );

                foreach (array_keys($fifoRequests) as $position => $index) {
                    $distributionRows[$index]['hpp'] = $fifoResults[$position]['blended_hpp'];
                }
            }

            $this->insertDistributionItems($distributionRows);

            // Check if there are still pending items in entitlement (partial vs completed)
            $pendingEntitlementItems = collect();
            if ($entitlement) {
                $pendingEntitlementItems = $entitlement->items->reject(
                    function ($entitlementItem) use ($student, $distributedByBaseCode, $distributedByItem, $distributedInRequest) {
                        $entItemObj = $entitlementItem->item;
                        if ($student->gender && $entItemObj && $entItemObj->gender && $entItemObj->gender !== 'U' && $student->gender !== $entItemObj->gender) {
                            return true;
                        }

                        $entBaseCode = $entItemObj?->base_code;

                        $productKey = $entBaseCode ?? (string) $entitlementItem->item_id;
                        $alreadyDistributedTotal = (int) ($entBaseCode
                                ? ($distributedByBaseCode[$entBaseCode] ?? 0)
                                : ($distributedByItem[$entitlementItem->item_id] ?? 0))
                            + (int) ($distributedInRequest[$productKey] ?? 0);

                        return $alreadyDistributedTotal >= (int) $entitlementItem->quantity;
                    }
                )->values();
            }

            $studentSizesByBaseCode = [];
            $sizeProfile = $pendingEntitlementItems->isEmpty() ? null : $student->activeSizeProfile;
            if ($sizeProfile && $entitlement) {
                $contextItems = $context['submitted']->merge($context['byBaseCode']->flatten());
                $entitlementItems = $entitlement->items->map(fn ($entitlementItem) => $entitlementItem->item)->filter();
                $allItems = $contextItems->merge($entitlementItems)->unique('id');

                $categoryIds = $allItems->pluck('category_id')->filter()->unique()->values()->all();
                $categoryModels = $categoryIds === [] ? collect() : ItemCategory::whereIn('id', $categoryIds)->get()->keyBy('id');
                $categories = $categoryModels->map(fn (ItemCategory $category) => $category->code)->all();

                foreach ($allItems as $contextItem) {
                    if ($contextItem->category_id && isset($categoryModels[$contextItem->category_id])) {
                        $contextItem->setRelation('category', $categoryModels[$contextItem->category_id]);
                    }
                }

                foreach ($entitlement->items as $entitlementItem) {
                    $item = $entitlementItem->item;
                    if (! $item) {
                        continue;
                    }

                    $catCode = $categories[$item->category_id] ?? null;
                    $stored = $catCode === 'UNF' ? $sizeProfile->baju_size
                        : ($catCode === 'SHO' ? $sizeProfile->sepatu_size : null);

                    if (empty($stored)) {
                        continue;
                    }

                    $resolved = $this->studentSizeService->resolveSizeValue($item, $stored);
                    $label = $resolved['label'] ?? $stored;

                    $studentSizesByBaseCode[$entitlementItem->item_id] = $label;
                    if ($item->base_code) {
                        $studentSizesByBaseCode[$item->base_code] = $label;
                    }
                }
            }
            foreach ($pendingEntitlementItems as $entitlementItem) {
                $entBaseCode = $entitlementItem->item?->base_code;

                $allFullyStocked = false;
                $expectedSize = $studentSizesByBaseCode[$entitlementItem->item_id]
                    ?? $studentSizesByBaseCode[$entBaseCode ?? ''] ?? '-';
                $autoNotes[] = ($entitlementItem->item?->name ?? 'Barang')." (Ukuran {$expectedSize}) ditunda/belum diambil";
            }

            if (! $allFullyStocked) {
                $finalNotes = $manualNote;
                if (! empty($autoNotes)) {
                    $autoNotesStr = 'Sistem: '.implode(' | ', $autoNotes);
                    $finalNotes = $finalNotes ? $finalNotes.' | '.$autoNotesStr : $autoNotesStr;
                }
                $transaction->update([
                    'status' => 'partial',
                    'notes' => $finalNotes,
                ]);
            }

            $loadedTransaction = null;

            DB::afterCommit(function () use (&$loadedTransaction) {
                $transaction = $loadedTransaction;

                if (! $transaction instanceof DistributionTransaction) {
                    return;
                }

                app(NotificationService::class)->sendDistributionConfirmation($transaction);

                if ($transaction->status === 'partial') {
                    app(NotificationService::class)->sendShortageAlert($transaction);
                }
            });

            $distributionItems = $transaction->items()->get();
            $distributionItems->each(function (DistributionItem $distributionItem) use ($scheduleAllowedItems, $context) {
                $item = $scheduleAllowedItems->get($distributionItem->item_id)
                    ?? $context['submitted']->get($distributionItem->item_id);

                if ($item) {
                    $distributionItem->setRelation('item', $item);
                }
            });

            $transaction->setRelation('items', $distributionItems);
            $transaction->setRelation('student', $student);
            $transaction->setRelation('schedule', $schedule);

            $loadedTransaction = $transaction;

            return $loadedTransaction;
        }, attempts: 5);
    }

    /**
     * Preload every item, variant, balance, price and deferred price the distribution
     * loop needs, so the loop itself never issues a query per row.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<int, Item>  $allowedItems
     * @return array{
     *     submitted: Collection<int, Item>,
     *     byBaseCode: Collection<string, Collection<int, Item>>,
     *     balances: Collection<string, StockBalance>,
     *     prices: Collection<int, float>,
     *     deferredPrices: Collection<int, float>,
     *     distributedByItem: Collection<int, int>,
     *     distributedByBaseCode: Collection<string, int>,
     *     existingTransactions: bool
     * }
     */
    private function preloadDistributionContext(
        Student $student,
        ?DistributionSchedule $schedule,
        array $items,
        Collection $allowedItems,
        ?Entitlement $entitlement,
        ?string $entitlementPeriod = null,
        ?string $effectiveLevel = null,
        bool $isBacklogClaim = false
    ): array {
        $submittedIds = collect($items)
            ->pluck('item_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $submitted = $submittedIds === []
            ? collect()
            : $allowedItems->whereIn('id', $submittedIds)->keyBy('id');

        $baseCodes = collect($items)
            ->map(fn (array $row) => $row['base_code'] ?? null)
            ->filter()
            ->merge($submitted->pluck('base_code')->filter())
            ->unique()
            ->values()
            ->all();

        $byBaseCode = $baseCodes === []
            ? collect()
            : $allowedItems
                ->filter(fn (Item $item) => in_array($item->base_code, $baseCodes, true))
                ->groupBy('base_code');

        $this->hydrateEntitlementItems($entitlement, $submitted, $byBaseCode);

        $relevantIds = collect($submitted->keys())
            ->merge($byBaseCode->flatten()->pluck('id'))
            ->merge($entitlement ? $entitlement->items->pluck('item_id') : [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        // One pass over this student's existing distribution rows for the same entitlement scope
        // (dynamic realtime check across ALL schedules — Poin 10).
        $historyRows = DB::table('distribution_transactions as dt')
            ->leftJoin('distribution_items as di', 'di.transaction_id', '=', 'dt.id')
            ->leftJoin('items', 'di.item_id', '=', 'items.id')
            ->where('dt.student_id', $student->id)
            ->where('dt.status', '!=', 'cancelled')
            ->whereNull('dt.deleted_at')
            ->when(filled($entitlementPeriod) || filled($effectiveLevel), function ($q) use ($entitlementPeriod, $effectiveLevel, $schedule) {
                $q->where(function ($scope) use ($entitlementPeriod, $effectiveLevel, $schedule) {
                    if (filled($entitlementPeriod)) {
                        $scope->where(function ($matched) use ($entitlementPeriod, $effectiveLevel, $schedule) {
                            $matched->where('dt.entitlement_period', $entitlementPeriod);
                            if (filled($effectiveLevel)) {
                                $matched->where(function ($lv) use ($effectiveLevel, $schedule) {
                                    $lv->where('dt.student_level_at_distribution', $effectiveLevel);
                                    if ($schedule) {
                                        $lv->orWhere(function ($untagged) use ($schedule) {
                                            $untagged->whereNull('dt.student_level_at_distribution')
                                                ->where('dt.schedule_id', $schedule->id);
                                        });
                                    } else {
                                        $lv->orWhereNull('dt.student_level_at_distribution');
                                    }
                                });
                            }
                        })->orWhere(function ($legacy) use ($entitlementPeriod, $effectiveLevel, $schedule) {
                            $legacy->whereNull('dt.entitlement_period')
                                ->where(function ($periodScope) use ($entitlementPeriod, $schedule) {
                                    $periodScope->where('dt.period', $entitlementPeriod);
                                    if ($schedule) {
                                        $periodScope->orWhere('dt.schedule_id', $schedule->id);
                                    }
                                });
                            if (filled($effectiveLevel)) {
                                $legacy->where(function ($lv) use ($effectiveLevel, $schedule) {
                                    $lv->where('dt.student_level_at_distribution', $effectiveLevel);
                                    if ($schedule) {
                                        $lv->orWhere(function ($untagged) use ($schedule) {
                                            $untagged->whereNull('dt.student_level_at_distribution')
                                                ->where('dt.schedule_id', $schedule->id);
                                        });
                                    }
                                });
                            }
                        });
                    } elseif (filled($effectiveLevel)) {
                        $scope->where('dt.student_level_at_distribution', $effectiveLevel);
                        if ($schedule) {
                            $scope->orWhere(function ($untagged) use ($schedule) {
                                $untagged->whereNull('dt.student_level_at_distribution')
                                    ->where('dt.schedule_id', $schedule->id);
                            });
                        }
                    }
                });
            })
            ->get([
                'dt.schedule_id',
                'dt.status',
                'di.id as distribution_item_id',
                'di.item_id',
                'di.quantity',
                'di.selling_price_at_distribution',
                'items.base_code',
            ]);

        $existingTransactions = ($isBacklogClaim || ! $schedule)
            ? false
            : $historyRows->contains(
                fn ($row) => (int) $row->schedule_id === (int) $schedule->id
            );

        $distributedByItem = $historyRows->whereNotNull('item_id')
            ->groupBy('item_id')
            ->map(fn (Collection $group) => (int) $group->sum('quantity'));

        $distributedByBaseCode = $historyRows->whereNotNull('base_code')
            ->groupBy('base_code')
            ->map(fn (Collection $group) => (int) $group->sum('quantity'));

        $deferredPrices = collect();

        if ($relevantIds === []) {
            return [
                'submitted' => $submitted,
                'byBaseCode' => $byBaseCode,
                'balances' => collect(),
                'prices' => collect(),
                'deferredPrices' => $deferredPrices,
                'distributedByItem' => $distributedByItem,
                'distributedByBaseCode' => $distributedByBaseCode,
                'existingTransactions' => $existingTransactions,
            ];
        }

        $balances = StockBalance::whereIn('item_id', $relevantIds)
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (StockBalance $balance) => $balance->item_id.'-'.$balance->variant_id);

        // Always resolve active selling price at physical pickup date (Poin 19 & Poin 22).
        $effectiveDate = now()->toDateString();

        $prices = ItemPrice::whereIn('item_id', $relevantIds)
            ->where(function ($q) use ($effectiveDate) {
                $q->where('effective_date', '<=', $effectiveDate)
                    ->orWhereNull('effective_date');
            })
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('item_id')
            ->map(fn ($group) => (float) $group->first()->selling_price);

        return [
            'submitted' => $submitted,
            'byBaseCode' => $byBaseCode,
            'balances' => $balances,
            'prices' => $prices,
            'deferredPrices' => $deferredPrices,
            'distributedByItem' => $distributedByItem,
            'distributedByBaseCode' => $distributedByBaseCode,
            'existingTransactions' => $existingTransactions,
        ];
    }

    /**
     * Resolve historical level & study program/generation profile for a period/level record
     * so cross-semester claims resolve the student's historical entitlement package accurately.
     *
     * @return array{level: string, probe: Student}
     */
    private function resolveHistoricalProfileForRecord(Student $student, ?string $period = null, ?string $explicitLevel = null): array
    {
        $student->loadMissing(['studyProgram.faculty', 'generation', 'semesterHistories.studyProgram.faculty']);
        $histories = $student->semesterHistories;

        $matchedHistory = null;
        if (filled($explicitLevel) && filled($period)) {
            $matchedHistory = $histories->first(
                fn ($h) => $h->student_level === $explicitLevel && $h->period === $period
            );
        }
        if (! $matchedHistory && filled($explicitLevel)) {
            $matchedHistory = $histories->where('student_level', $explicitLevel)->sortByDesc('id')->first();
        }
        if (! $matchedHistory && filled($period)) {
            $matchedHistory = $histories->where('period', $period)->sortByDesc('id')->first();
        }

        $originLevel = (filled($explicitLevel) ? trim((string) $explicitLevel) : null)
            ?? $matchedHistory?->student_level
            ?? ($student->student_level ?: 'Y1S1');

        $historyProdiId = $matchedHistory?->study_program_id ?? $student->study_program_id;
        $historyGenId = $matchedHistory?->generation_id ?? $student->generation_id;

        if ($historyProdiId !== $student->study_program_id
            || $historyGenId !== $student->generation_id
            || $originLevel !== $student->student_level
        ) {
            $probe = $student->replicate(['entitlement_code']);
            $probe->study_program_id = $historyProdiId;
            $probe->generation_id = $historyGenId;
            $probe->student_level = $originLevel;
            $probe->setRelation('studyProgram', $matchedHistory?->studyProgram ?? $student->studyProgram);
            $probe->entitlement_code = $matchedHistory?->entitlement_code ?: Student::generateEntitlementCode($probe);

            return ['level' => $originLevel, 'probe' => $probe];
        }

        return ['level' => $originLevel, 'probe' => $student];
    }

    /**
     * Attach variants/category to the entitlement item models using the already
     * loaded collections, so size resolution does not query per entitlement row.
     *
     * @param  Collection<int, Item>  $submitted
     * @param  Collection<string, Collection<int, Item>>  $byBaseCode
     */
    private function hydrateEntitlementItems(?Entitlement $entitlement, $submitted, $byBaseCode): void
    {
        if (! $entitlement || $entitlement->items->isEmpty()) {
            return;
        }

        $known = $submitted->all();
        foreach ($byBaseCode as $group) {
            foreach ($group as $item) {
                $known[$item->id] = $item;
            }
        }

        $missingIds = $entitlement->items
            ->pluck('item_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => isset($known[$id]))
            ->unique()
            ->values()
            ->all();

        if ($missingIds !== []) {
            foreach (Item::with('variants')->whereIn('id', $missingIds)->get() as $item) {
                $known[$item->id] = $item;
            }
        }

        foreach ($entitlement->items as $entitlementItem) {
            $source = $known[(int) $entitlementItem->item_id] ?? null;

            if (! $source) {
                continue;
            }

            $entitlementItem->setRelation('item', $source);
        }
    }

    /**
     * Resolve the best item row for a base code + size from the preloaded context,
     * preferring the row that still has stock.
     *
     * @param  array{byBaseCode: Collection<string, Collection<int, Item>>, balances: Collection<string, StockBalance>}  $context
     */
    private function resolveItemFromContext(array $context, string $baseCode, ?string $size): ?Item
    {
        $candidates = $context['byBaseCode']->get($baseCode);

        if (! $candidates) {
            return null;
        }

        $matching = $candidates->filter(
            fn (Item $item) => $item->variants->contains(fn (ItemVariant $variant) => $variant->size === $size)
        );

        if ($matching->isEmpty()) {
            return null;
        }

        return $matching->sortByDesc(function (Item $item) use ($context, $size) {
            $variant = $item->variants->first(fn (ItemVariant $candidate) => $candidate->size === $size);

            if (! $variant) {
                return 0;
            }

            return $context['balances']->get($item->id.'-'.$variant->id)?->quantity ?? 0;
        })->first();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertDistributionItems(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $now = now();
        foreach ($rows as $index => $row) {
            $rows[$index]['created_at'] = $now;
            $rows[$index]['updated_at'] = $now;
        }

        DistributionItem::insert(array_values($rows));
    }

    private function logSizeChange(Student $student, Item $item, string $oldSize, string $newSize, User $staff): void
    {
        $student->loadMissing('activeSizeProfile.sizeItems');
        $sizeProfile = $student->activeSizeProfile;
        if (! $sizeProfile) {
            return;
        }

        $item->loadMissing('category');

        $resolved = $this->studentSizeService->resolveSizeValue($item, $newSize);
        $newCode = $resolved['code'] ?? $newSize;
        $newLabel = $resolved['label'] ?? $newSize;

        $sizeItem = StudentSizeItem::where('size_profile_id', $sizeProfile->id)
            ->where('item_id', $item->id)
            ->first();

        if (! $sizeItem) {
            $sizeItem = StudentSizeItem::create([
                'size_profile_id' => $sizeProfile->id,
                'item_id' => $item->id,
                'size' => $newCode,
                'change_count' => 1,
            ]);

            StudentSizeHistory::create([
                'size_item_id' => $sizeItem->id,
                'old_size' => $oldSize,
                'new_size' => $newCode,
                'changed_by' => $staff->id,
                'changed_at' => now(),
            ]);
        } elseif ($sizeItem->size !== $newCode) {
            StudentSizeHistory::create([
                'size_item_id' => $sizeItem->id,
                'old_size' => $oldSize,
                'new_size' => $newCode,
                'changed_by' => $staff->id,
                'changed_at' => now(),
            ]);

            $sizeItem->update([
                'size' => $newCode,
                'change_count' => $sizeItem->change_count + 1,
            ]);
        }

        $catCode = $item->category?->code;
        if ($catCode === 'UNF') {
            $sizeProfile->update(['baju_size' => $newLabel]);
        } elseif ($catCode === 'SHO') {
            $sizeProfile->update(['sepatu_size' => $newLabel]);
        }
    }
}
