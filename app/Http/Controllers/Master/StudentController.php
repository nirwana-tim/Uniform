<?php

namespace App\Http\Controllers\Master;

use App\Exports\CredentialsExport;
use App\Exports\StudentExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Models\DistributionItem;
use App\Models\Student;
use App\Models\StudentGeneration;
use App\Models\StudentLevel;
use App\Models\StudyProgram;
use App\Services\EntitlementService;
use App\Services\Finance\EligibilityService;
use App\Services\Master\StudentService;
use App\Services\NotificationService;
use App\Services\StudentSizeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentController extends Controller
{
    public function __construct(
        protected StudentService $studentService
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $query = Student::with(['studyProgram', 'generation', 'studentLevel', 'eligibilityRecords']);

        if ($search = $request->input('q')) {
            $search = $this->escapeLike($search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nim', 'like', "%{$search}%")
                    ->orWhere('email_kampus', 'like', "%{$search}%");
            });
        }

        if ($studyProgramId = $request->input('study_program_id')) {
            $query->where('study_program_id', $studyProgramId);
        }

        if ($generationId = $request->input('generation_id')) {
            $query->where('generation_id', $generationId);
        }

        $perPage = (int) $request->input('per_page', 20);
        $perPage = in_array($perPage, [10, 20, 50, 100]) ? $perPage : 20;

        $students = $query->latest()->paginate($perPage);

        if ($request->ajax()) {
            return response()->json([
                'html' => view('master.student._table', compact('students'))->render(),
                'pagination' => view('components.alpine-pagination', ['paginator' => $students])->render(),
            ]);
        }

        $studyPrograms = StudyProgram::with('faculty')->orderBy('name')->get();
        $generations = StudentGeneration::orderBy('name')->get();

        return view('master.student.index', compact(
            'students',
            'studyPrograms',
            'generations',
            'perPage',
        ));
    }

    public function generateIndex(Request $request): View
    {
        $studentsWithoutAccount = Student::whereNull('user_id')
            ->with(['studyProgram', 'generation', 'studentLevel'])
            ->paginate(10, ['*'], 'account_page');

        $studentsPending = Student::whereNotNull('user_id')
            ->whereHas('user', fn ($q) => $q->where('must_change_password', true))
            ->with(['studyProgram', 'generation', 'user'])
            ->orderBy('nim')
            ->limit(100)
            ->get();

        $notificationService = app(NotificationService::class);
        $latestEmails = $notificationService->latestAccountNotificationsForStudents($studentsPending);
        $studentsPending = $studentsPending->map(function (Student $student) use ($latestEmails) {
            $student->latest_email = $latestEmails[$student->id] ?? null;

            return $student;
        });

        $totalStudents = cache()->remember('student-count-total', 120, fn () => Student::count());
        $totalWithAccount = cache()->remember('student-count-with-account', 120, fn () => Student::whereNotNull('user_id')->count());
        $totalWithoutAccount = cache()->remember('student-count-without-account', 120, fn () => Student::whereNull('user_id')->count());

        return view('master.student.generate', compact(
            'studentsWithoutAccount',
            'studentsPending',
            'totalStudents',
            'totalWithAccount',
            'totalWithoutAccount',
        ));
    }

    public function create(): View
    {
        $studyPrograms = StudyProgram::with('faculty')->orderBy('name')->get();
        $sizeOptions = app(StudentSizeService::class)->getAvailableSizeOptions();
        $eligibilityService = app(EligibilityService::class);
        $eligibilityPeriods = $eligibilityService->availablePeriods();
        $defaultPeriod = $eligibilityService->resolveWritePeriod();

        return view('master.student.create', compact(
            'studyPrograms',
            'sizeOptions',
            'eligibilityPeriods',
            'defaultPeriod',
        ));
    }

    public function store(StudentRequest $request): RedirectResponse
    {
        $this->studentService->store($request->validated());

        return redirect()->route('students.index')->with('success', 'Mahasiswa berhasil ditambahkan.');
    }

    public function show(Student $student): View
    {
        $student->load(['studyProgram.faculty', 'generation', 'user', 'studentLevel', 'eligibilityRecords']);

        return view('master.student.show', compact('student'));
    }

    public function entitlement(Student $student): View
    {
        $semesterHistories = $this->studentService->getSemesterHistory($student);
        $entitlement = app(EntitlementService::class)->getEntitlement($student, null, true);

        return view('master.student._entitlement', compact('student', 'entitlement', 'semesterHistories'));
    }

    public function receivedItems(Student $student): View
    {
        $receivedItems = DistributionItem::whereHas('transaction', fn ($q) => $q
            ->where('student_id', $student->id)
            ->whereIn('status', ['completed', 'partial'])
        )
            ->with(['item', 'transaction.schedule'])
            ->get()
            ->filter(fn ($di) => $di->item !== null)
            ->groupBy(fn ($di) => $di->item->base_code ?? $di->item_id)
            ->map(fn ($items) => [
                'item' => $items->first()?->item,
                'total_qty' => $items->sum('quantity'),
                'details' => $items->map(fn ($di) => [
                    'quantity' => $di->quantity,
                    'schedule' => $di->transaction?->schedule?->name ?? (
                        $di->transaction?->is_backlog_claim
                            ? 'Klaim Backlog ('.($di->transaction->student_level_at_distribution ?: '-').' · '.($di->transaction->entitlement_period ?: '-').')'
                            : '-'
                    ),
                    'date' => $di->transaction?->pickup_time?->format('d/m/Y H:i:s') ?? '-',
                    'size' => $di->actual_size ?? $di->expected_size ?? '-',
                ]),
            ]);

        return view('master.student._received-items', compact('receivedItems'));
    }

    public function transactions(Student $student): View
    {
        $student->load([
            'distributionTransactions' => fn ($q) => $q->latest(),
            'distributionTransactions.items.item',
            'distributionTransactions.schedule',
        ]);

        return view('master.student._transactions', compact('student'));
    }

    public function edit(Student $student): View
    {
        $student->load(['activeSizeProfile', 'eligibilityRecords']);
        $studyPrograms = StudyProgram::with('faculty')->orderBy('name')->get();
        $studentLevels = StudentLevel::orderBy('kode')->get();
        $sizeOptions = app(StudentSizeService::class)->getAvailableSizeOptions();
        $eligibilityService = app(EligibilityService::class);
        $eligibilityPeriods = $eligibilityService->availablePeriods();
        $defaultPeriod = $student->eligibilityRecords?->period ?? $eligibilityService->resolveWritePeriod();

        return view('master.student.edit', compact(
            'student',
            'studyPrograms',
            'studentLevels',
            'sizeOptions',
            'eligibilityPeriods',
            'defaultPeriod',
        ));
    }

    public function update(StudentRequest $request, Student $student): RedirectResponse
    {
        $this->studentService->update($student, $request->validated());

        return redirect()->route('students.index')->with('success', 'Data mahasiswa berhasil diperbarui.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        $this->studentService->destroy($student);

        return redirect()->route('students.index')->with('success', 'Mahasiswa berhasil dihapus.');
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
        ]);

        $students = Student::whereIn('id', $validated['student_ids'])
            ->whereNull('user_id')
            ->get();

        $generated = [];
        $failed = [];

        foreach ($students as $student) {
            try {
                [$user, $password] = $this->studentService->generateAccount($student);
            } catch (\Throwable $e) {
                $failed[] = "{$student->nim} - {$student->name}: {$e->getMessage()}";

                continue;
            }

            $generated[] = [
                'name' => $student->name,
                'nim' => $student->nim,
                'password' => $password,
            ];
        }

        if (empty($generated)) {
            return redirect()->route('students.generate-index')
                ->with('info', 'Tidak ada akun baru yang digenerate.')
                ->with('generation_failures', $failed);
        }

        $message = 'Berhasil membuat '.count($generated).' akun mahasiswa. Distributed kredensial di halaman berikut.';

        if (! empty($failed)) {
            $message .= ' '.count($failed).' mahasiswa dilewati (lihat detail).';
        }

        return redirect()->route('students.credentials')
            ->with('success', $message)
            ->with('generation_failures', $failed);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
            'generation_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return (new StudentExport(
            search: $validated['q'] ?? null,
            studyProgramId: isset($validated['study_program_id']) ? (int) $validated['study_program_id'] : null,
            generationId: isset($validated['generation_id']) ? (int) $validated['generation_id'] : null,
        ))->download('students-'.now()->format('Ymd').'.xlsx');
    }

    public function promoteForm(Request $request): View|JsonResponse
    {
        $query = Student::with(['studyProgram.faculty', 'generation', 'studentLevel', 'eligibilityRecords']);

        if ($search = $request->input('q')) {
            $search = $this->escapeLike($search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nim', 'like', "%{$search}%");
            });
        }

        $students = $query->latest()->paginate(20);

        if ($request->ajax()) {
            $html = view('master.student._promote-table', compact('students'))->render();
            $pagination = view('components.alpine-pagination', ['paginator' => $students])->render();

            return response()->json(compact('html', 'pagination'));
        }

        $generations = StudentGeneration::orderBy('name')->get();
        $studyPrograms = StudyProgram::with('faculty')->orderBy('name')->get();
        $eligibilityService = app(EligibilityService::class);
        $periods = $eligibilityService->availablePeriods();
        $defaultPeriod = $eligibilityService->resolveNextPeriod();

        return view('master.student.promote', compact('students', 'generations', 'studyPrograms', 'periods', 'defaultPeriod'));
    }

    public function promote(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
            'target_generation_id' => ['nullable', 'integer', 'exists:student_generations,id'],
            'target_study_program_id' => ['nullable', 'integer', 'exists:study_programs,id'],
            'new_period' => ['nullable', 'string', 'max:50'],
        ]);

        $count = $this->studentService->promoteStudents(
            $validated['student_ids'],
            $validated['target_generation_id'] ?? null,
            $validated['target_study_program_id'] ?? null,
            $validated['new_period'] ?? null,
        );

        return redirect()->route('students.index')
            ->with('success', "{$count} mahasiswa berhasil dipromosikan ke semester/level berikutnya dan status kelayakan baru di-set Unpaid.");
    }

    public function generateAll(Request $request): RedirectResponse
    {
        $students = Student::whereNull('user_id')->get();

        if ($students->isEmpty()) {
            return redirect()->route('students.generate-index')
                ->with('info', 'Semua mahasiswa sudah memiliki akun.');
        }

        $generated = [];
        $failed = [];

        foreach ($students as $student) {
            try {
                [$user, $password] = $this->studentService->generateAccount($student);
            } catch (\Throwable $e) {
                $failed[] = "{$student->nim} - {$student->name}: {$e->getMessage()}";

                continue;
            }

            $generated[] = [
                'name' => $student->name,
                'nim' => $student->nim,
                'password' => $password,
            ];
        }

        $message = 'Berhasil membuat '.count($generated).' akun mahasiswa. Distributed kredensial di halaman berikut.';

        if (! empty($failed)) {
            $message .= ' '.count($failed).' mahasiswa dilewati (lihat detail).';
        }

        return redirect()->route('students.credentials')
            ->with('success', $message)
            ->with('generation_failures', $failed);
    }

    public function showCredentials(): View
    {
        $students = Student::whereNotNull('user_id')
            ->whereHas('user', fn ($q) => $q->where('must_change_password', true))
            ->with(['studyProgram', 'generation', 'user'])
            ->orderBy('nim')
            ->get();

        $notificationService = app(NotificationService::class);
        $latestEmails = $notificationService->latestAccountNotificationsForStudents($students);

        $students = $students->map(function (Student $student) use ($latestEmails) {
            $student->latest_email = $latestEmails[$student->id] ?? null;

            return $student;
        });

        $totalStudents = cache()->remember('student-count-total', 120, fn () => Student::count());
        $totalWithAccount = cache()->remember('student-count-with-account', 120, fn () => Student::whereNotNull('user_id')->count());
        $totalWithoutAccount = cache()->remember('student-count-without-account', 120, fn () => Student::whereNull('user_id')->count());

        return view('master.student.credentials', compact(
            'students',
            'totalStudents',
            'totalWithAccount',
            'totalWithoutAccount',
        ));
    }

    public function getPassword(Student $student): JsonResponse
    {
        abort_unless($this->canViewCredentials(), 403);

        $password = $this->studentService->defaultPasswordFor($student);

        return response()->json([
            'password' => $password,
            'message' => $password ? null : 'Password sudah diubah oleh mahasiswa.',
        ]);
    }

    public function exportCredentials(): BinaryFileResponse
    {
        $students = Student::whereNotNull('user_id')
            ->with(['studyProgram', 'user'])
            ->orderBy('nim')
            ->get()
            ->each(fn (Student $student) => $student->resolved_password = $this->studentService->defaultPasswordFor($student));

        return (new CredentialsExport($students->all()))
            ->download('kredensial-'.now()->format('Ymdhis').'.xlsx');
    }

    public function resetPassword(Student $student): RedirectResponse
    {
        if (! $student->user_id) {
            return redirect()->route('students.credentials')
                ->with('error', 'Mahasiswa belum memiliki akun.');
        }

        [$user, $password] = $this->studentService->resetPassword($student);

        return redirect()->route('students.credentials')
            ->with('success', "Password untuk {$student->name} ({$student->nim}) berhasil di-reset.");
    }

    public function resendEmail(Student $student): RedirectResponse
    {
        if (! $student->user_id) {
            return redirect()->route('students.credentials')
                ->with('error', 'Mahasiswa belum memiliki akun.');
        }

        $password = $this->studentService->defaultPasswordFor($student);

        if (! $password) {
            return redirect()->route('students.credentials')
                ->with('error', "Password {$student->name} ({$student->nim}) sudah diubah, kredensial default tidak berlaku lagi. Gunakan Reset Password bila perlu.");
        }

        $sent = app(NotificationService::class)->resendStudentAccount($student, $password);

        return redirect()->route('students.credentials')
            ->with($sent ? 'success' : 'error', $sent
                ? "Email kredensial untuk {$student->name} berhasil dikirim."
                : 'Email gagal dikirim. Periksa konfigurasi SMTP atau coba lagi.');
    }

    public function resendAllFailed(): RedirectResponse
    {
        $students = Student::whereNotNull('user_id')
            ->whereHas('user', fn ($q) => $q->where('must_change_password', true))
            ->with('user')
            ->get();

        if ($students->isEmpty()) {
            return redirect()->route('students.credentials')
                ->with('info', 'Tidak ada kredensial yang tersedia untuk dikirim ulang.');
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($students as $student) {
            $password = $this->studentService->defaultPasswordFor($student);

            if (! $password) {
                $skipped++;

                continue;
            }

            $ok = app(NotificationService::class)->resendStudentAccount($student, $password);
            $ok ? $sent++ : $failed++;
        }

        $message = "{$sent} email berhasil dikirim ulang";
        $message .= $failed ? ", {$failed} gagal" : '';
        $message .= $skipped ? ", {$skipped} dilewati karena password sudah diubah." : '.';

        return redirect()->route('students.credentials')
            ->with($failed ? 'warning' : 'success', $message);
    }

    private function canViewCredentials(): bool
    {
        $user = auth()->user();

        return $user && $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function toggleStatus(Student $student): RedirectResponse
    {
        $newStatus = match ($student->status) {
            'active' => 'leave',
            'leave' => 'active',
            default => 'active',
        };

        $this->studentService->update($student, ['status' => $newStatus]);

        $label = $newStatus === 'leave' ? 'Cuti' : 'Aktif';

        return redirect()->back()
            ->with('success', "Status mahasiswa {$student->name} ({$student->nim}) berhasil diubah menjadi {$label}.");
    }
}
