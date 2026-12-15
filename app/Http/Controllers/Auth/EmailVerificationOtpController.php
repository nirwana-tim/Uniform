<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\Master\StudentService;
use App\Services\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class EmailVerificationOtpController extends Controller
{
    public function __construct(
        protected StudentService $studentService,
        protected OtpService $otpService,
    ) {}

    public function sendOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email_kampus' => ['required', 'email', 'max:255', 'ends_with:@krw.horizon.ac.id'],
        ]);

        $student = Student::where('user_id', Auth::id())->first();
        abort_unless($student, 403, 'Data mahasiswa untuk akun Anda belum terhubung. Silakan hubungi admin kampus.');

        $emailTakenByUser = User::where('email', $validated['email_kampus'])
            ->where('id', '!=', Auth::id())
            ->exists();
        $emailTakenByStudent = Student::withTrashed()
            ->where('email_kampus', $validated['email_kampus'])
            ->where('id', '!=', $student->id)
            ->exists();

        if ($emailTakenByUser || $emailTakenByStudent) {
            return back()->withErrors([
                'email_kampus' => 'Email kampus ini sudah digunakan oleh akun lain.',
            ]);
        }

        session()->forget(['pending_email', 'otp_attempts']);

        $code = $this->otpService->issue(Auth::user(), $student->nim, $validated['email_kampus'], 'email_verification');

        try {
            Mail::raw("Kode verifikasi email kampus Anda: $code\n\nKode berlaku 10 menit.", function ($message) use ($validated) {
                $message->to($validated['email_kampus'])
                    ->subject('Verifikasi Email Kampus - UniStock');
            });
        } catch (\Throwable $e) {
            $this->otpService->invalidateActive(Auth::user(), $validated['email_kampus'], 'email_verification');

            Log::warning('Gagal mengirim email verifikasi kampus', [
                'user_id' => Auth::id(),
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('dashboard')
                ->with('warning', 'Gagal mengirim email verifikasi. Coba lagi nanti.');
        }

        session(['pending_email' => $validated['email_kampus']]);

        return redirect()->route('student.email.verify-form')
            ->with('success', 'Kode OTP telah dikirim ke email kampus Anda.');
    }

    public function showVerifyForm(): View
    {
        if (! session('pending_email')) {
            return view('auth.verify-email-otp', ['email' => '']);
        }

        return view('auth.verify-email-otp', ['email' => session('pending_email')]);
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $student = Student::where('user_id', Auth::id())->first();
        abort_unless($student, 403, 'Data mahasiswa untuk akun Anda belum terhubung. Silakan hubungi admin kampus.');
        $pendingEmail = session('pending_email');

        if (! $pendingEmail) {
            return redirect()->route('dashboard')
                ->withErrors(['error' => 'Session tidak valid. Silakan mulai ulang.']);
        }

        $result = $this->otpService->verify(Auth::user(), $pendingEmail, 'email_verification', $validated['code']);

        if ($result === 'locked') {
            session()->forget(['pending_email', 'otp_attempts']);

            return redirect()->route('dashboard')
                ->withErrors(['error' => 'Terlalu banyak percobaan. Silakan kirim ulang OTP.']);
        }

        if ($result !== 'verified') {
            session(['otp_attempts' => (int) session('otp_attempts', 0) + 1]);

            return back()->withErrors(['code' => 'Kode OTP tidak valid atau sudah kedaluwarsa.']);
        }

        session()->forget(['pending_email', 'otp_attempts']);

        $this->studentService->verifyEmailKampus($student, $pendingEmail);

        return redirect()->route('dashboard')
            ->with('success', 'Email kampus berhasil diverifikasi!');
    }
}
