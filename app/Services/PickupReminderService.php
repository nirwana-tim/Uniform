<?php

namespace App\Services;

use App\Mail\PickupReminderMail;
use App\Models\DistributionSchedule;
use App\Models\EligibilityRecord;
use App\Models\EmailNotification;
use App\Models\SmtpSetting;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PickupReminderService
{
    public function __construct(
        private readonly EntitlementService $entitlementService,
        private readonly QrCodeService $qrCodeService,
    ) {}

    /**
     * Find all eligible students who have not picked up or only partially picked up their uniforms
     * (includes missed schedules / cross-semester backlog claims — Poin 12 & Poin 22).
     *
     * @return Collection<int, array{
     *     student: Student,
     *     period: string,
     *     student_level: string,
     *     status: string,
     *     total_entitled: int,
     *     total_taken: int,
     *     pending_items: array<int, array{name: string, size: string, remaining_qty: int}>,
     *     last_reminded_at: mixed,
     *     schedule: DistributionSchedule|null
     * }>
     */
    public function getUnclaimedStudents(
        ?string $period = null,
        ?int $studyProgramId = null,
        ?int $generationId = null,
        ?string $statusFilter = null,
        ?string $search = null
    ): Collection {
        $records = EligibilityRecord::query()
            ->with(['student' => fn ($q) => $q->with(['studyProgram.faculty', 'generation', 'sizeProfile', 'semesterHistories.studyProgram.faculty'])])
            ->where('is_eligible', true)
            ->when(filled($period), fn ($q) => $q->where('period', $period))
            ->whereHas('student', function ($q) use ($studyProgramId, $generationId, $search) {
                $q->whereNull('deleted_at')
                    ->where('status', 'active')
                    ->when($studyProgramId, fn ($sq) => $sq->where('study_program_id', $studyProgramId))
                    ->when($generationId, fn ($gq) => $gq->where('generation_id', $generationId))
                    ->when(filled($search), function ($kq) use ($search) {
                        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $search);
                        $kq->where(function ($sub) use ($escaped) {
                            $sub->where('name', 'like', "%{$escaped}%")
                                ->orWhere('nim', 'like', "%{$escaped}%");
                        });
                    });
            })
            ->orderByDesc('id')
            ->get();

        if ($records->isEmpty()) {
            return collect();
        }

        if (blank($period)) {
            $studentsWithNamedPeriod = $records
                ->filter(fn (EligibilityRecord $r): bool => filled($r->period) && $r->period !== 'default')
                ->pluck('student_id')
                ->unique()
                ->flip();

            $records = $records->reject(
                fn (EligibilityRecord $r): bool => $r->period === 'default' && $studentsWithNamedPeriod->has($r->student_id)
            )->values();
        }

        $studentIds = $records->pluck('student_id')->unique()->values()->all();

        $takenRows = DB::table('distribution_items as di')
            ->join('distribution_transactions as dt', 'dt.id', '=', 'di.transaction_id')
            ->join('items as i', 'i.id', '=', 'di.item_id')
            ->whereIn('dt.student_id', $studentIds)
            ->whereIn('dt.status', ['completed', 'partial'])
            ->whereNull('dt.deleted_at')
            ->select(
                'dt.student_id',
                'dt.entitlement_period',
                'dt.student_level_at_distribution',
                'i.base_code',
                'di.item_id',
                DB::raw('SUM(di.quantity) as total_qty')
            )
            ->groupBy('dt.student_id', 'dt.entitlement_period', 'dt.student_level_at_distribution', 'i.base_code', 'di.item_id')
            ->get();

        $lastReminders = EmailNotification::query()
            ->whereIn('student_id', $studentIds)
            ->where('type', 'pickup_reminder')
            ->where('status', 'sent')
            ->select('student_id', DB::raw('MAX(sent_at) as last_sent'))
            ->groupBy('student_id')
            ->pluck('last_sent', 'student_id');

        $schedulesByPeriod = DistributionSchedule::query()
            ->whereNotNull('period')
            ->orderByDesc('date')
            ->get()
            ->groupBy('period');

        $preloadedEntitlements = $this->entitlementService->preloadActiveEntitlements(['items.item.category']);

        $results = collect();

        foreach ($records as $record) {
            $student = $record->student;
            if (! $student) {
                continue;
            }

            $originLevel = $record->student_level ?: (
                $student->semesterHistories
                    ->where('period', $record->period)
                    ->sortByDesc('id')
                    ->first()?->student_level
                ?? $student->student_level
            );

            $historyMatch = $student->semesterHistories
                ->first(fn ($h) => $h->student_level === $originLevel && $h->period === $record->period)
                ?? $student->semesterHistories->where('student_level', $originLevel)->sortByDesc('id')->first();

            $probeStudent = $student;
            if ($historyMatch && ($historyMatch->study_program_id !== $student->study_program_id
                || $historyMatch->generation_id !== $student->generation_id
                || $originLevel !== $student->student_level)
            ) {
                $probeStudent = $student->replicate(['entitlement_code']);
                $probeStudent->study_program_id = $historyMatch->study_program_id ?? $student->study_program_id;
                $probeStudent->generation_id = $historyMatch->generation_id ?? $student->generation_id;
                $probeStudent->student_level = $originLevel;
                $probeStudent->setRelation('studyProgram', $historyMatch->studyProgram ?? $student->studyProgram);
                $probeStudent->entitlement_code = $historyMatch->entitlement_code ?: Student::generateEntitlementCode($probeStudent);
            }

            $entitlement = $this->entitlementService->resolveFromPreloaded($preloadedEntitlements, $probeStudent, $originLevel);

            if (! $entitlement || $entitlement->items->isEmpty()) {
                continue;
            }

            $studentTaken = $takenRows->filter(function ($row) use ($student, $record, $originLevel) {
                if ((int) $row->student_id !== (int) $student->id) {
                    return false;
                }

                if ($record->period !== 'default' && filled($row->entitlement_period)) {
                    if ($row->entitlement_period !== $record->period) {
                        return false;
                    }

                    return $row->student_level_at_distribution === null
                        || $row->student_level_at_distribution === $originLevel;
                }

                return $row->student_level_at_distribution === $originLevel;
            });

            $takenByBaseCode = $studentTaken->whereNotNull('base_code')
                ->groupBy('base_code')
                ->map(fn ($g) => (int) $g->sum('total_qty'));
            $takenByItemId = $studentTaken->groupBy('item_id')
                ->map(fn ($g) => (int) $g->sum('total_qty'));

            $pendingItems = [];
            $totalEntitled = 0;
            $totalTaken = 0;

            foreach ($entitlement->items as $entItem) {
                $item = $entItem->item;
                if (! $item) {
                    continue;
                }

                if ($student->gender && $item->gender && $item->gender !== 'U' && $student->gender !== $item->gender) {
                    continue;
                }

                $qtyEntitled = (int) $entItem->quantity;
                $qtyTaken = $item->base_code
                    ? (int) ($takenByBaseCode[$item->base_code] ?? 0)
                    : (int) ($takenByItemId[$item->id] ?? 0);

                $totalEntitled += $qtyEntitled;
                $totalTaken += min($qtyEntitled, $qtyTaken);

                $remaining = max(0, $qtyEntitled - $qtyTaken);
                if ($remaining > 0) {
                    $sizeLabel = '-';
                    if ($student->sizeProfile) {
                        $catCode = $item->category?->code;
                        $sizeLabel = match ($catCode) {
                            'SHO' => $student->sizeProfile->sepatu_size ?: '-',
                            'UNF' => $student->sizeProfile->baju_size ?: '-',
                            default => '-',
                        };
                    }

                    $pendingItems[] = [
                        'name' => $item->name,
                        'size' => $sizeLabel,
                        'remaining_qty' => $remaining,
                    ];
                }
            }

            if ($pendingItems === []) {
                continue;
            }

            $status = $totalTaken > 0 ? 'partial' : 'not_taken';

            if (filled($statusFilter) && $statusFilter !== $status) {
                continue;
            }

            $matchingSchedule = ($schedulesByPeriod->get($record->period) ?? collect())
                ->first(function (DistributionSchedule $schedule) use ($student, $originLevel): bool {
                    if ($schedule->student_level !== null && $schedule->student_level !== $originLevel) {
                        return false;
                    }
                    if ($schedule->faculty_id !== null && (int) $schedule->faculty_id !== (int) ($student->studyProgram?->faculty_id ?? 0)) {
                        return false;
                    }
                    if ($schedule->study_program_id !== null && (int) $schedule->study_program_id !== (int) $student->study_program_id) {
                        return false;
                    }
                    if ($schedule->generation_id !== null && (int) $schedule->generation_id !== (int) $student->generation_id) {
                        return false;
                    }

                    return true;
                });

            $results->push([
                'student' => $student,
                'period' => $record->period,
                'student_level' => $originLevel,
                'status' => $status,
                'total_entitled' => $totalEntitled,
                'total_taken' => $totalTaken,
                'pending_items' => $pendingItems,
                'last_reminded_at' => $lastReminders[$student->id] ?? null,
                'schedule' => $matchingSchedule,
            ]);
        }

        return $results;
    }

    /**
     * @param  array<int, array{name: string, size: string, remaining_qty: int}>  $pendingItems
     * @param  array{pickup_date: string, pickup_time: string, pickup_location: string, custom_message?: ?string}  $pickupInfo
     */
    public function sendReminder(Student $student, string $period, array $pendingItems, array $pickupInfo, ?int $scheduleId = null): bool
    {
        $email = $student->resolveNotificationEmail();

        if (! SmtpSetting::isActiveConfigured() && ! app()->environment('testing')) {
            EmailNotification::create([
                'student_id' => $student->id,
                'schedule_id' => $scheduleId,
                'type' => 'pickup_reminder',
                'status' => 'skipped',
                'error_message' => 'SMTP belum dikonfigurasi',
            ]);

            return false;
        }

        if (! $email) {
            EmailNotification::create([
                'student_id' => $student->id,
                'schedule_id' => $scheduleId,
                'type' => 'pickup_reminder',
                'status' => 'failed',
                'error_message' => 'Email mahasiswa tidak tersedia',
            ]);

            return false;
        }

        $notification = EmailNotification::create([
            'student_id' => $student->id,
            'schedule_id' => $scheduleId,
            'type' => 'pickup_reminder',
            'status' => 'pending',
        ]);

        try {
            $qrDataUrl = null;
            try {
                $qrDataUrl = $this->qrCodeService->getQrPngDataUrl($student, 200);
            } catch (\Throwable) {
                // QR generation optional if GD missing in minimal environment
            }

            Mail::to($email)->send(new PickupReminderMail(
                student: $student,
                period: $period,
                pickupDate: $pickupInfo['pickup_date'],
                pickupTime: $pickupInfo['pickup_time'],
                pickupLocation: $pickupInfo['pickup_location'],
                pendingItems: $pendingItems,
                qrDataUrl: $qrDataUrl,
                customMessage: $pickupInfo['custom_message'] ?? null,
            ));

            $notification->update(['status' => 'sent', 'sent_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Gagal kirim email pengingat pengambilan seragam', [
                'student_id' => $student->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            $notification->update(['status' => 'failed', 'error_message' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @param  array{pickup_date: string, pickup_time: string, pickup_location: string, custom_message?: ?string}  $pickupInfo
     * @return array{sent: int, failed: int}
     */
    public function blastReminders(Collection $targets, array $pickupInfo): array
    {
        if (! app()->environment('testing') && function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $sent = 0;
        $failed = 0;

        foreach ($targets->chunk(50) as $chunk) {
            foreach ($chunk as $entry) {
                $ok = $this->sendReminder(
                    $entry['student'],
                    $entry['period'],
                    $entry['pending_items'],
                    $pickupInfo,
                    $entry['schedule']?->id
                );

                $ok ? $sent++ : $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }
}
