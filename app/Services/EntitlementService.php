<?php

namespace App\Services;

use App\Models\DistributionSchedule;
use App\Models\Entitlement;
use App\Models\EntitlementItem;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EntitlementService
{
    /**
     * Preload all active entitlements with requested relations for O(1) in-memory lookups
     * inside loops (eliminating N+1 queries in reporting, reminders, and backlog checks).
     *
     * @param  list<string>  $with
     * @return Collection<string, Collection<int, Entitlement>>
     */
    public function preloadActiveEntitlements(array $with = ['items.item.category', 'items.item.variants']): Collection
    {
        return Entitlement::query()
            ->where('is_active', true)
            ->with($with)
            ->get()
            ->groupBy('code');
    }

    /**
     * Resolve entitlement for a student from a preloaded map (zero SQL queries).
     *
     * @param  Collection<string, Collection<int, Entitlement>>  $preloadedByCode
     */
    public function resolveFromPreloaded(Collection $preloadedByCode, Student $student, ?string $overrideLevel = null): ?Entitlement
    {
        $targetLevel = $overrideLevel ?? $student->student_level;
        $generationId = $student->generation_id;

        $candidateCodes = [];
        $facultyCode = $student->studyProgram?->faculty?->code ?? '';
        $prodiCode = $student->studyProgram?->code ?? '';
        if ($targetLevel && $facultyCode && $prodiCode) {
            $candidateCodes[] = $targetLevel.$facultyCode.$prodiCode;
        }
        if ($student->entitlement_code && ! in_array($student->entitlement_code, $candidateCodes, true)) {
            $candidateCodes[] = $student->entitlement_code;
        }

        foreach ($candidateCodes as $code) {
            $bucket = $preloadedByCode->get($code);
            if (! $bucket || $bucket->isEmpty()) {
                continue;
            }

            $levelMatches = $bucket->filter(
                fn (Entitlement $ent) => $ent->student_level === $targetLevel || $ent->student_level === null
            )->sortBy(fn (Entitlement $ent): int => $ent->student_level === $targetLevel ? 0 : 1);

            if ($generationId) {
                $genMatch = $levelMatches->first(fn (Entitlement $ent) => (int) $ent->generation_id === (int) $generationId);
                if ($genMatch) {
                    return $genMatch;
                }
            }

            $globalMatch = $levelMatches->first(fn (Entitlement $ent) => $ent->generation_id === null);
            if ($globalMatch) {
                return $globalMatch;
            }
        }

        return null;
    }

    /**
     * Resolve active entitlement for a student.
     * Poin 21: Prioritizes generation-specific entitlement (`generation_id = $student->generation_id`),
     * then falls back to legacy global (`generation_id IS NULL`) if none is configured for that generation.
     */
    public function getEntitlement(Student $student, ?DistributionSchedule $schedule = null, bool $eagerLoadItem = true, ?string $overrideLevel = null): ?Entitlement
    {
        $targetLevel = $overrideLevel ?? $schedule?->student_level ?? $student->student_level;
        $itemsRelation = $eagerLoadItem ? 'items.item' : 'items';
        $generationId = $student->generation_id;

        $candidateCodes = [];

        $facultyCode = $student->studyProgram?->faculty?->code ?? '';
        $prodiCode = $student->studyProgram?->code ?? '';
        if ($targetLevel && $facultyCode && $prodiCode) {
            $candidateCodes[] = $targetLevel.$facultyCode.$prodiCode;
        }

        if ($student->entitlement_code && ! in_array($student->entitlement_code, $candidateCodes, true)) {
            $candidateCodes[] = $student->entitlement_code;
        }

        foreach ($candidateCodes as $code) {
            // 1. Exact generation match first (Poin 21)
            if ($generationId) {
                $genMatch = Entitlement::where('code', $code)
                    ->where('generation_id', $generationId)
                    ->where('is_active', true)
                    ->where(function ($q) use ($targetLevel) {
                        $q->where('student_level', $targetLevel)
                            ->orWhereNull('student_level');
                    })
                    ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$targetLevel])
                    ->with($itemsRelation)
                    ->first();

                if ($genMatch) {
                    return $genMatch;
                }
            }

            // 2. Fallback to legacy global (generation_id IS NULL)
            $globalMatch = Entitlement::where('code', $code)
                ->whereNull('generation_id')
                ->where('is_active', true)
                ->where(function ($q) use ($targetLevel) {
                    $q->where('student_level', $targetLevel)
                        ->orWhereNull('student_level');
                })
                ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$targetLevel])
                ->with($itemsRelation)
                ->first();

            if ($globalMatch) {
                return $globalMatch;
            }
        }

        return null;
    }

    public function validateEligibility(Student $student, ?string $period = null): bool
    {
        if (filled($period)) {
            return $student->isEligibleForPeriod($period);
        }

        $eligibility = $student->eligibilityRecords()->latest('id')->first();

        return (bool) ($eligibility && $eligibility->is_eligible);
    }

    public function createEntitlement(array $data): Entitlement
    {
        return DB::transaction(function () use ($data) {
            $entitlement = Entitlement::create([
                'generation_id' => $data['generation_id'] ?? null,
                'code' => $data['code'],
                'student_level' => $data['student_level'] ?? null,
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $itemData) {
                    EntitlementItem::updateOrCreate(
                        [
                            'entitlement_id' => $entitlement->id,
                            'item_id' => $itemData['item_id'],
                        ],
                        ['quantity' => $itemData['quantity'] ?? 1]
                    );
                }
            }

            $fresh = $entitlement->fresh(['items.item', 'generation']);

            return $fresh ?? $entitlement;
        });
    }

    public function updateEntitlement(Entitlement $entitlement, array $data): Entitlement
    {
        return DB::transaction(function () use ($entitlement, $data) {
            $entitlement->update([
                'generation_id' => array_key_exists('generation_id', $data) ? $data['generation_id'] : $entitlement->generation_id,
                'code' => $data['code'] ?? $entitlement->code,
                'student_level' => $data['student_level'] ?? $entitlement->student_level,
                'description' => $data['description'] ?? $entitlement->description,
                'is_active' => $data['is_active'] ?? $entitlement->is_active,
            ]);

            if (isset($data['items']) && is_array($data['items'])) {
                $itemIds = array_values(array_filter(array_map(
                    fn ($row) => is_array($row) && isset($row['item_id']) ? (int) $row['item_id'] : null,
                    $data['items']
                )));

                if ($itemIds === []) {
                    $entitlement->items()->delete();
                } else {
                    $entitlement->items()->whereNotIn('item_id', $itemIds)->delete();
                }

                foreach ($data['items'] as $itemData) {
                    EntitlementItem::updateOrCreate(
                        [
                            'entitlement_id' => $entitlement->id,
                            'item_id' => $itemData['item_id'],
                        ],
                        ['quantity' => $itemData['quantity'] ?? 1]
                    );
                }
            }

            $fresh = $entitlement->fresh(['items.item', 'generation']);

            return $fresh ?? $entitlement;
        });
    }

    public function deleteEntitlement(Entitlement $entitlement): void
    {
        DB::transaction(function () use ($entitlement) {
            $entitlement->items()->delete();
            $entitlement->delete();
        });
    }
}
