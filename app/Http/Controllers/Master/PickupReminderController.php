<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentGeneration;
use App\Models\StudyProgram;
use App\Services\Finance\EligibilityService;
use App\Services\PickupReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class PickupReminderController extends Controller
{
    public function __construct(
        private readonly PickupReminderService $reminderService,
        private readonly EligibilityService $eligibilityService,
    ) {}

    public function index(Request $request): View
    {
        $period = $request->input('period');
        $studyProgramId = $request->integer('study_program_id') ?: null;
        $generationId = $request->integer('generation_id') ?: null;
        $statusFilter = $request->input('status');
        $search = $request->input('q');

        $allUnclaimed = $this->reminderService->getUnclaimedStudents(
            $period,
            $studyProgramId,
            $generationId,
            $statusFilter,
            $search
        );

        $periods = $this->eligibilityService->availablePeriods();
        $studyPrograms = StudyProgram::orderBy('name')->get();
        $generations = StudentGeneration::orderByDesc('code')->get();

        $totalUnclaimed = $allUnclaimed->count();
        $totalNotTaken = $allUnclaimed->where('status', 'not_taken')->count();
        $totalPartial = $allUnclaimed->where('status', 'partial')->count();

        $perPage = 50;
        $page = max(1, (int) $request->input('page', 1));
        $unclaimed = new LengthAwarePaginator(
            $allUnclaimed->forPage($page, $perPage)->values(),
            $totalUnclaimed,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('distribution.pickup-reminder.index', compact(
            'unclaimed',
            'periods',
            'studyPrograms',
            'generations',
            'period',
            'studyProgramId',
            'generationId',
            'statusFilter',
            'search',
            'totalUnclaimed',
            'totalNotTaken',
            'totalPartial'
        ));
    }

    public function blast(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'pickup_date' => ['required', 'string', 'max:100'],
            'pickup_time' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
            'q' => ['nullable', 'string', 'max:100'],
            'period' => ['nullable', 'string', 'max:50'],
            'study_program_id' => ['nullable', 'integer'],
            'generation_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:not_taken,partial'],
            'targets' => ['nullable', 'array'],
            'targets.*' => ['string', 'max:100'],
            'target_mode' => ['nullable', 'string', 'in:all,selected'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer'],
        ]);

        if (($validated['target_mode'] ?? null) === 'selected'
            && empty($validated['targets'])
            && empty($validated['student_ids'])
        ) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['targets' => 'Pilih minimal satu mahasiswa pada tabel untuk mengirim reminder.']);
        }

        $targets = $this->reminderService->getUnclaimedStudents(
            $validated['period'] ?? null,
            $validated['study_program_id'] ?? null,
            $validated['generation_id'] ?? null,
            $validated['status'] ?? null,
            $validated['q'] ?? null
        );

        if (($validated['target_mode'] ?? null) !== 'all') {
            if (! empty($validated['targets'])) {
                $selectedPairs = array_flip($validated['targets']);
                $targets = $targets->filter(
                    fn (array $entry) => isset($selectedPairs[$entry['student']->id.'|'.$entry['period']])
                )->values();
            } elseif (! empty($validated['student_ids'])) {
                $selectedIds = array_map('intval', $validated['student_ids']);
                $targets = $targets->filter(fn (array $entry) => in_array((int) $entry['student']->id, $selectedIds, true))->values();
            }
        }

        if ($targets->isEmpty()) {
            return redirect()->back()->with('info', 'Tidak ada mahasiswa belum ambil yang sesuai filter untuk dikirim pengingat.');
        }

        $result = $this->reminderService->blastReminders($targets, [
            'pickup_date' => $validated['pickup_date'],
            'pickup_time' => $validated['pickup_time'],
            'pickup_location' => $validated['pickup_location'],
            'custom_message' => $validated['custom_message'] ?? null,
        ]);

        $msg = "Blasting selesai: {$result['sent']} email pengingat berhasil dikirim";
        if ($result['failed'] > 0) {
            $msg .= ", {$result['failed']} gagal/dilewati (cek konfigurasi SMTP atau email mahasiswa).";
        } else {
            $msg .= '.';
        }

        return redirect()->back()->with($result['failed'] > 0 ? 'warning' : 'success', $msg);
    }

    public function sendSingle(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'period' => ['required', 'string', 'max:50'],
            'pickup_date' => ['required', 'string', 'max:100'],
            'pickup_time' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'custom_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $entry = $this->reminderService->getUnclaimedStudents($validated['period'])
            ->first(fn (array $row) => (int) $row['student']->id === (int) $student->id);

        if (! $entry) {
            return redirect()->back()->with('info', "Mahasiswa {$student->name} tidak memiliki item tertunda pada periode {$validated['period']}.");
        }

        $sent = $this->reminderService->sendReminder(
            $student,
            $entry['period'],
            $entry['pending_items'],
            [
                'pickup_date' => $validated['pickup_date'],
                'pickup_time' => $validated['pickup_time'],
                'pickup_location' => $validated['pickup_location'],
                'custom_message' => $validated['custom_message'] ?? null,
            ],
            $entry['schedule']?->id
        );

        return redirect()->back()->with(
            $sent ? 'success' : 'error',
            $sent
                ? "Email pengingat berhasil dikirim ke {$student->name} ({$student->nim})."
                : "Gagal mengirim email pengingat ke {$student->name}. Pastikan email valid dan SMTP aktif."
        );
    }
}
