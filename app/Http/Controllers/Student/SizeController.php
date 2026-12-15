<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\DistributionSchedule;
use App\Models\DistributionTransaction;
use App\Models\SizeChangeEvent;
use App\Models\SizeEventSubmission;
use App\Models\Student;
use App\Services\Master\StudentService;
use App\Services\QrCodeService;
use App\Services\StudentSizeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SizeController extends Controller
{
    public function __construct(
        private readonly StudentSizeService $sizeService,
        private readonly QrCodeService $qrCodeService,
    ) {}

    public function index(): View
    {
        $student = $this->resolveStudentOrAbort();
        $student->load(['activeSizeProfile', 'studyProgram', 'generation']);

        $events = $this->sizeService->getEventsForStudent($student);

        $eventIds = $events->pluck('id');
        $submissions = SizeEventSubmission::where('student_id', $student->id)
            ->whereIn('event_id', $eventIds)
            ->get()
            ->keyBy('event_id');

        $activeEvent = $events->first();
        $submission = $activeEvent ? $submissions->get($activeEvent->id) : null;
        $canEdit = $activeEvent ? $activeEvent->canEdit($student) : false;
        $remainingChanges = $activeEvent ? max(0, $activeEvent->max_changes - ($submission?->submission_count ?? 0)) : 0;

        $profile = $student->activeSizeProfile;

        return view('student.sizes-index', compact(
            'student', 'events', 'activeEvent', 'submissions', 'submission',
            'canEdit', 'remainingChanges', 'profile'
        ));
    }

    public function input(SizeChangeEvent $event): View
    {
        $student = $this->resolveStudentOrAbort();

        if (! $event->isApplicableToStudent($student)) {
            abort(403, 'Event ini tidak berlaku untuk kamu.');
        }

        $sizeOptions = $this->sizeService->getSizeOptions($event);

        $profile = $student->activeSizeProfile;
        $currentSizes = [
            'baju' => $profile?->baju_size ?? null,
            'sepatu' => $profile?->sepatu_size ?? null,
        ];

        $submission = SizeEventSubmission::where('student_id', $student->id)
            ->where('event_id', $event->id)->first();
        $submissionCount = $submission?->submission_count ?? 0;
        $canEdit = $event->canEdit($student);
        $remainingChanges = max(0, $event->max_changes - $submissionCount);

        return view('student.size-input', compact(
            'student', 'event', 'sizeOptions', 'currentSizes',
            'canEdit', 'remainingChanges'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $student = $this->resolveStudentOrAbort();

        $validated = $request->validate([
            'sizes' => 'required|array',
            'sizes.baju' => 'nullable|string|max:10',
            'sizes.sepatu' => 'nullable|string|max:10',
            'event_id' => 'required|integer|exists:size_change_events,id',
        ]);

        try {
            $this->sizeService->saveSizes($student, $validated['sizes'], $validated['event_id']);
        } catch (\RuntimeException $e) {
            return redirect()->route('student.sizes.index')
                ->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return back()->withInput()
                ->with('error', 'Terjadi kesalahan basis data saat menyimpan ukuran. Silakan coba lagi.');
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()
                ->with('error', 'Terjadi kesalahan tak terduga saat menyimpan ukuran. Silakan coba lagi.');
        }

        return redirect()->route('student.sizes.index')
            ->with('success', 'Ukuran seragam berhasil diperbarui.');
    }

    public function scheduleDetail(DistributionSchedule $schedule): View
    {
        $student = $this->resolveStudentOrAbort();
        $student->loadMissing(['studyProgram.faculty', 'semesterHistories.studyProgram.faculty']);

        $schedule = DistributionSchedule::whereKey($schedule->id)
            ->where('is_active', true)
            ->forStudentIncludingHistory($student)
            ->with(['items.item.category', 'faculty', 'generation', 'studyProgram'])
            ->firstOrFail();

        return view('student.schedules.show', compact('student', 'schedule'));
    }

    public function qr(): View
    {
        $student = $this->resolveStudentOrAbort();
        $student->load([
            'activeSizeProfile',
            'studyProgram.faculty',
            'generation',
            'eligibilityRecords',
            'semesterHistories.studyProgram.faculty',
        ]);

        $semesterHistories = app(StudentService::class)->getSemesterHistory($student);
        $eligibleBacklogEntries = $semesterHistories
            ->filter(fn (array $sem): bool => ($sem['is_eligible'] ?? false) && ($sem['total_remaining'] ?? 0) > 0)
            ->values();
        $hasEligibleBacklog = $eligibleBacklogEntries->isNotEmpty();
        $eligibleBacklogItemCount = (int) $eligibleBacklogEntries->sum('total_remaining');

        $isCurrentEligible = $student->eligibilityRecords ? (bool) $student->eligibilityRecords->is_eligible : false;
        $isEligible = $isCurrentEligible || $hasEligibleBacklog;

        $qrDataUrl = null;
        $qrError = null;
        try {
            $qrDataUrl = $this->qrCodeService->getQrPngDataUrl($student);
        } catch (\Throwable $e) {
            report($e);
            $qrError = 'Kode QR sedang tidak dapat dibuat. Silakan muat ulang atau tunjukkan NIM Anda ke petugas.';
        }

        $activeSchedules = DistributionSchedule::upcomingForStudent($student)
            ->with(['items.item'])
            ->take(5)
            ->get();

        $events = $this->sizeService->getEventsForStudent($student);
        $activeEvent = $events->first();
        $profile = $student->activeSizeProfile;
        $sizeSummary = $this->sizeService->getSizeCompletionSummary($student, $activeEvent);
        $completedSizeCount = $sizeSummary['completed'];
        $totalRequiredSizes = $sizeSummary['total'];

        return view('student.qr-show', compact(
            'student',
            'activeSchedules',
            'qrDataUrl',
            'qrError',
            'isEligible',
            'hasEligibleBacklog',
            'eligibleBacklogItemCount',
            'activeEvent',
            'profile',
            'completedSizeCount',
            'totalRequiredSizes'
        ));
    }

    public function items(): View
    {
        $student = $this->resolveStudentOrAbort();
        $student->load(['studyProgram', 'generation']);

        $receivedTransactions = DistributionTransaction::with(['items.item.category', 'schedule'])
            ->where('student_id', $student->id)
            ->whereIn('status', ['completed', 'partial'])
            ->latest()
            ->get();

        $semesterHistories = app(StudentService::class)->getSemesterHistory($student);
        $semesterPendingEntries = $semesterHistories
            ->flatMap(function (array $sem) {
                return collect($sem['items'])
                    ->filter(fn (array $row): bool => ($row['remaining_qty'] ?? 0) > 0)
                    ->map(fn (array $row): array => [
                        'student_level' => $sem['student_level'],
                        'period' => $sem['period'],
                        'is_eligible' => $sem['is_eligible'],
                        'payment_status' => $sem['payment_status'],
                        'item' => $row['item'],
                        'item_name' => $row['item_name'],
                        'entitled_qty' => $row['entitled_qty'],
                        'taken_qty' => $row['taken_qty'],
                        'remaining_qty' => $row['remaining_qty'],
                        'status' => $row['status'],
                    ]);
            })
            ->values();

        return view('student.items', compact(
            'student',
            'receivedTransactions',
            'semesterHistories',
            'semesterPendingEntries'
        ));
    }

    private function resolveStudentOrAbort(?int $userId = null): Student
    {
        $resolvedUserId = $userId ?? auth()->id();
        $student = $resolvedUserId ? Student::where('user_id', $resolvedUserId)->first() : null;
        abort_unless($student, 403, 'Data mahasiswa untuk akun Anda belum terhubung. Silakan hubungi admin kampus.');

        return $student;
    }
}
