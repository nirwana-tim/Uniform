<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('email') && ! $request->has('login')) {
            $request->merge(['login' => $request->input('email')]);
        }

        $validated = $request->validate([
            'login' => ['required', 'string', 'max:255'],
        ]);

        $email = $validated['login'];

        if (! str_contains($email, '@')) {
            $student = Student::where('nim', $email)->first();

            if (! $student || ! $student->user) {
                return back()->with('status', __(Password::RESET_LINK_SENT));
            }

            $email = $student->user->email;
        }

        $user = User::where('email', $email)->first();

        if (! $user || ! $user->is_active) {
            return back()->with('status', __(Password::RESET_LINK_SENT));
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        try {
            $status = Password::sendResetLink(
                ['email' => $email]
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email reset password', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->withErrors([
                'login' => 'Gagal mengirim email reset password. Layanan email sedang bermasalah, silakan coba lagi nanti atau hubungi admin.',
            ]);
        }

        if ($status === Password::INVALID_USER || $status === Password::RESET_LINK_SENT) {
            return back()->with('status', __(Password::RESET_LINK_SENT));
        }

        return back()->withInput()->withErrors(['login' => __($status)]);
    }
}
