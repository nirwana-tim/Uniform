<?php

namespace App\Services;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemSize;
use App\Models\ItemVariant;
use App\Models\SizeChangeEvent;
use App\Models\SizeEventSubmission;
use App\Models\Student;
use App\Models\StudentSizeItem;
use App\Models\StudentSizeProfile;
use App\Services\Master\StudentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StudentSizeService
{
    /** @var array<string, int|null> */
    private array $categoryIds = [];

    /** @var array<string, array<int, Collection<int, array{code: string, label: string}>>> */
    private array $sizePairs = [];

    /** @var array<string, array<int, int>> */
    private array $categoryItemIds = [];

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Item>
     */
    public function getEntitlementItems(Student $student): \Illuminate\Database\Eloquent\Collection
    {
        $student->loadMissing(['studyProgram.faculty', 'generation', 'semesterHistories.studyProgram.faculty']);

        $items = collect();
        $entitlement = app(EntitlementService::class)->getEntitlement($student, null, true);

        if ($entitlement) {
            $entitlement->loadMissing('items.item.category');
            $items = $items->concat($entitlement->items->pluck('item'));
        }

        $histories = app(StudentService::class)->getSemesterHistory($student);
        foreach ($histories as $semester) {
            if (($semester['total_remaining'] ?? 0) <= 0) {
                continue;
            }

            foreach ($semester['items'] ?? [] as $row) {
                if (($row['remaining_qty'] ?? 0) > 0 && ! empty($row['item'])) {
                    $items->push($row['item']);
                }
            }
        }

        $items = $items->filter(function ($i) use ($student) {
            if (! $i || ! $i->base_code) {
                return false;
            }

            if ($student->gender && $i->gender && $i->gender !== 'U' && $student->gender !== $i->gender) {
                return false;
            }

            return true;
        });

        if ($items->isEmpty()) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        $unique = $items->keyBy('base_code');

        $groupItems = Item::whereIn('base_code', $unique->keys())
            ->with(['variants', 'category'])
            ->get()
            ->groupBy('base_code');

        $unique->each(function ($item) use ($groupItems) {
            $group = $groupItems->get($item->base_code, collect());
            $allVariants = $group->flatMap->variants->unique('size')->values();
            $item->setRelation('variants', $allVariants);
            if ($first = $group->first()) {
                if ($first->relationLoaded('category') && $first->category) {
                    $item->setRelation('category', $first->category);
                }
            }
        });

        return new \Illuminate\Database\Eloquent\Collection($unique->values());
    }

    public function getEventsForStudent(Student $student): Collection
    {
        return SizeChangeEvent::where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->get()
            ->filter(fn ($event) => $event->isApplicableToStudent($student))
            ->values();
    }

    public function getActiveEventForStudent(Student $student): ?SizeChangeEvent
    {
        return $this->getEventsForStudent($student)->first();
    }

    /**
     * Get size options for baju and sepatu.
     * Selalu resolve dari flag is_baju/is_sepatu di item_sizes (terus up-to-date).
     * Tidak bergantung pada opsi yang disimpan saat event dibuat.
     */
    public function getSizeOptions(SizeChangeEvent $event): array
    {
        return $this->getAvailableSizeOptions();
    }

    /**
     * @return array{baju: array<int, string>, sepatu: array<int, string>}
     */
    public function getAvailableSizeOptions(): array
    {
        return [
            'baju' => $this->resolveAllFlaggedSizes('is_baju'),
            'sepatu' => $this->resolveAllFlaggedSizes('is_sepatu'),
        ];
    }

    /**
     * Compute required & completed uniform/shoe sizes for dashboard and QR progress labels.
     *
     * @return array{completed: int, total: int, requires_baju: bool, requires_sepatu: bool}
     */
    public function getSizeCompletionSummary(Student $student, ?SizeChangeEvent $event = null): array
    {
        $profile = $student->relationLoaded('activeSizeProfile')
            ? $student->activeSizeProfile
            : $student->activeSizeProfile()->first();

        $requiresBaju = true;
        $requiresSepatu = true;

        if ($event) {
            $hasExplicitBaju = ! empty($event->baju_size_options);
            $hasExplicitSepatu = ! empty($event->sepatu_size_options);

            if ($hasExplicitBaju || $hasExplicitSepatu) {
                $requiresBaju = $hasExplicitBaju;
                $requiresSepatu = $hasExplicitSepatu;
            } else {
                $options = $this->getSizeOptions($event);
                $requiresBaju = ! empty($options['baju']);
                $requiresSepatu = ! empty($options['sepatu']);
            }
        }

        $total = ($requiresBaju ? 1 : 0) + ($requiresSepatu ? 1 : 0);

        if ($total === 0) {
            $total = 2;
            $requiresBaju = true;
            $requiresSepatu = true;
        }

        $completed = 0;
        if ($requiresBaju && filled($profile?->baju_size)) {
            $completed++;
        }
        if ($requiresSepatu && filled($profile?->sepatu_size)) {
            $completed++;
        }

        return [
            'completed' => $completed,
            'total' => $total,
            'requires_baju' => $requiresBaju,
            'requires_sepatu' => $requiresSepatu,
        ];
    }

    /**
     * Save initial student sizes directly from admin form (Poin 8 — without requiring a SizeChangeEvent).
     */
    public function saveInitialSizes(Student $student, ?string $bajuSize, ?string $sepatuSize): void
    {
        $baju = filled($bajuSize) ? trim((string) $bajuSize) : null;
        $sepatu = filled($sepatuSize) ? trim((string) $sepatuSize) : null;

        if ($baju === null && $sepatu === null) {
            return;
        }

        DB::transaction(function () use ($student, $baju, $sepatu) {
            $profile = StudentSizeProfile::firstOrCreate(
                ['student_id' => $student->id],
                ['is_filled' => true, 'filled_at' => now()]
            );

            $updates = [
                'is_filled' => true,
                'filled_at' => $profile->filled_at ?? now(),
            ];

            if ($baju !== null) {
                $updates['baju_size'] = $baju;
            }

            if ($sepatu !== null) {
                $updates['sepatu_size'] = $sepatu;
            }

            $profile->update($updates);

            if ($baju !== null) {
                $this->syncGenericSizeItems($profile, 'UNF', $baju);
            }

            if ($sepatu !== null) {
                $this->syncGenericSizeItems($profile, 'SHO', $sepatu);
            }
        });
    }

    /**
     * Ambil semua flagged sizes dari item_sizes.
     * Jika flag belum diisi, fall back ke label varian yang tersedia di gudang.
     */
    private function resolveAllFlaggedSizes(string $flagColumn): array
    {
        try {
            $sizes = ItemSize::where($flagColumn, true)
                ->orderBy('code')
                ->pluck('label')
                ->toArray();

            if (! empty($sizes)) {
                return $sizes;
            }

            $fallback = ItemVariant::whereNotNull('size_label')
                ->where('size_label', '!=', '')
                ->distinct()
                ->orderBy('size')
                ->pluck('size_label')
                ->toArray();

            if (! empty($fallback)) {
                return $fallback;
            }
        } catch (\Throwable) {
            // Jika error (misal: table belum ada, migrasi belum jalan), lanjut ke fallback
        }

        return [];
    }

    /**
     * Normalize a size value (label or code) to its canonical code + label for a category.
     *
     * @return array{code: string, label: string}|null
     */
    public function normalizeSize(?string $value, string $categoryCode): ?array
    {
        if (empty($value)) {
            return null;
        }

        $categoryId = $this->resolveCategoryId($categoryCode);
        if (! $categoryId) {
            return ['code' => $value, 'label' => $value];
        }

        $pairs = $this->resolveSizePairs($categoryCode, $categoryId);

        foreach ($pairs as $group) {
            if ($group->isEmpty()) {
                continue;
            }

            $found = $this->resolveFromPairs($group, $value);
            if ($found) {
                return $found;
            }
        }

        return ['code' => $value, 'label' => $value];
    }

    private function resolveCategoryId(string $categoryCode): ?int
    {
        if (! array_key_exists($categoryCode, $this->categoryIds)) {
            $this->categoryIds[$categoryCode] = ItemCategory::where('code', $categoryCode)->value('id');
        }

        return $this->categoryIds[$categoryCode];
    }

    /**
     * @return array<int, Collection<int, array{code: string, label: string}>>
     */
    private function resolveSizePairs(string $categoryCode, int $categoryId): array
    {
        if (array_key_exists($categoryCode, $this->sizePairs)) {
            return $this->sizePairs[$categoryCode];
        }

        $sizePairs = ItemSize::whereHas('categories', fn ($q) => $q->where('item_category_id', $categoryId))
            ->get(['code', 'label'])
            ->map(fn ($size) => ['code' => $size->code, 'label' => $size->label]);

        $variantPairs = ItemVariant::whereHas('item', fn ($q) => $q->where('category_id', $categoryId))
            ->get(['size', 'size_label'])
            ->map(fn ($variant) => ['code' => $variant->size, 'label' => $variant->size_label]);

        return $this->sizePairs[$categoryCode] = [$sizePairs, $variantPairs];
    }

    /**
     * @return array<int, int>
     */
    private function resolveCategoryItemIds(string $categoryCode, int $categoryId): array
    {
        if (! array_key_exists($categoryCode, $this->categoryItemIds)) {
            $this->categoryItemIds[$categoryCode] = Item::where('category_id', $categoryId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->categoryItemIds[$categoryCode];
    }

    /**
     * Resolve a size value (label or code) to its canonical code + label for a given item.
     *
     * @return array{code: string, label: string}|null
     */
    public function resolveSizeValue(Item $item, ?string $value): ?array
    {
        if (empty($value)) {
            return null;
        }

        $item->loadMissing('variants', 'category');

        $pairs = $item->variants
            ->map(fn ($variant) => ['code' => $variant->size, 'label' => $variant->size_label]);

        if ($pairs->isNotEmpty()) {
            $found = $this->resolveFromPairs($pairs, $value);
            if ($found) {
                return $found;
            }
        }

        $categoryCode = $item->category?->code;
        if ($categoryCode) {
            $normalized = $this->normalizeSize($value, $categoryCode);
            if ($normalized) {
                return $normalized;
            }
        }

        return ['code' => $value, 'label' => $value];
    }

    /**
     * Match a value (code or label) against a collection of code/label pairs.
     *
     * @param  Collection<int, array{code: string, label: string}>  $pairs
     * @return array{code: string, label: string}|null
     */
    private function resolveFromPairs(Collection $pairs, string $value): ?array
    {
        $byCode = $pairs->firstWhere('code', $value);
        if ($byCode) {
            return ['code' => $byCode['code'], 'label' => $byCode['label']];
        }

        $byLabel = $pairs->firstWhere('label', $value);
        if ($byLabel) {
            return ['code' => $byLabel['code'], 'label' => $byLabel['label']];
        }

        return null;
    }

    /**
     * Keep the legacy per-item table in sync for a generic size (baju/sepatu).
     */
    private function syncGenericSizeItems(StudentSizeProfile $profile, string $categoryCode, ?string $size): void
    {
        if (empty($size)) {
            return;
        }

        $categoryId = $this->resolveCategoryId($categoryCode);
        if (! $categoryId) {
            return;
        }

        $normalized = $this->normalizeSize($size, $categoryCode);
        $code = $normalized['code'] ?? $size;

        $itemIds = $this->resolveCategoryItemIds($categoryCode, $categoryId);
        if ($itemIds === []) {
            return;
        }

        $existing = StudentSizeItem::where('size_profile_id', $profile->id)
            ->whereIn('item_id', $itemIds)
            ->get(['item_id', 'size', 'change_count', 'created_at'])
            ->keyBy('item_id');

        $now = now();
        $rows = [];

        foreach ($itemIds as $itemId) {
            $current = $existing->get($itemId);
            $changed = $current !== null && $current->size !== $code;
            $changeCount = $changed
                ? (int) $current->change_count + 1
                : (int) ($current?->change_count ?? 0);

            $rows[] = [
                'size_profile_id' => $profile->id,
                'item_id' => $itemId,
                'size' => $code,
                'change_count' => $changeCount,
                'created_at' => $current?->created_at ?? $now,
                'updated_at' => $now,
            ];
        }

        StudentSizeItem::upsert(
            $rows,
            ['size_profile_id', 'item_id'],
            ['size', 'change_count', 'updated_at']
        );
    }

    /**
     * Save student sizes (baju + sepatu) for a given event.
     *
     * @param  array{baju?: ?string, sepatu?: ?string}  $sizes
     */
    public function saveSizes(Student $student, array $sizes, ?int $eventId = null): void
    {
        $event = $eventId
            ? SizeChangeEvent::find($eventId)
            : $this->getActiveEventForStudent($student);

        if (! $event) {
            throw new \RuntimeException('Tidak ada event pengisian ukuran yang aktif saat ini.');
        }

        if (! $event->isApplicableToStudent($student)) {
            throw new \RuntimeException('Event ini tidak berlaku untuk kamu atau sudah tidak aktif.');
        }

        $baju = $sizes['baju'] ?? null;
        $sepatu = $sizes['sepatu'] ?? null;

        if (empty($baju) && empty($sepatu)) {
            throw new \RuntimeException('Pilih minimal satu ukuran (Baju atau Sepatu).');
        }

        $options = $this->getSizeOptions($event);

        if (empty($options['baju']) && ! empty($baju)) {
            Log::warning('Opsi ukuran baju kosong; ukuran diterima apa adanya.', ['event_id' => $event->id, 'size' => $baju]);
        }

        if (empty($options['sepatu']) && ! empty($sepatu)) {
            Log::warning('Opsi ukuran sepatu kosong; ukuran diterima apa adanya.', ['event_id' => $event->id, 'size' => $sepatu]);
        }

        if (! empty($baju) && ! empty($options['baju'])) {
            $matchedBaju = ItemSize::query()
                ->where('is_baju', true)
                ->where(fn ($q) => $q->where('label', $baju)->orWhere('code', $baju))
                ->value('label') ?? $baju;
            if (! in_array($matchedBaju, $options['baju'], true)) {
                throw new \RuntimeException('Ukuran Baju tidak tersedia pada event ini.');
            }
            $baju = $matchedBaju;
        }

        if (! empty($sepatu) && ! empty($options['sepatu'])) {
            $matchedSepatu = ItemSize::query()
                ->where('is_sepatu', true)
                ->where(fn ($q) => $q->where('label', $sepatu)->orWhere('code', $sepatu))
                ->value('label') ?? $sepatu;
            if (! in_array($matchedSepatu, $options['sepatu'], true)) {
                throw new \RuntimeException('Ukuran Sepatu tidak tersedia pada event ini.');
            }
            $sepatu = $matchedSepatu;
        }

        DB::transaction(function () use ($student, $baju, $sepatu, $event) {
            $now = now();

            StudentSizeProfile::insertOrIgnore([
                'student_id' => $student->id,
                'is_filled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $profile = StudentSizeProfile::where('student_id', $student->id)
                ->lockForUpdate()
                ->firstOrFail();

            SizeEventSubmission::insertOrIgnore([
                'student_id' => $student->id,
                'event_id' => $event->id,
                'submission_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $submission = SizeEventSubmission::where('student_id', $student->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->firstOrFail();

            $submissionCount = (int) $submission->submission_count;

            if (! $event->allow_reedit && $submissionCount > 0) {
                throw new \RuntimeException(
                    'Ukuran hanya boleh diisi sekali untuk event ini (re-edit tidak diizinkan).'
                );
            }

            if ($submissionCount >= $event->max_changes) {
                throw new \RuntimeException(
                    'Kamu sudah mencapai batas maksimal pengisian ('.$event->max_changes.'x) untuk event ini.'
                );
            }

            if (! empty($baju)) {
                $profile->update(['baju_size' => $baju]);
                $this->syncGenericSizeItems($profile, 'UNF', $baju);
            }

            if (! empty($sepatu)) {
                $profile->update(['sepatu_size' => $sepatu]);
                $this->syncGenericSizeItems($profile, 'SHO', $sepatu);
            }

            $submission->increment('submission_count');

            $profile->update([
                'is_filled' => true,
                'filled_at' => $profile->filled_at ?? now(),
            ]);
        });
    }
}
