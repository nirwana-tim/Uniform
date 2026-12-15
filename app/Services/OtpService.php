<?php

namespace App\Services;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OtpService
{
    public function issue(User $user, string $nim, string $email, string $type, int $ttlMinutes = 10): string
    {
        return DB::transaction(function () use ($user, $nim, $email, $type, $ttlMinutes): string {
            OtpCode::where('user_id', $user->id)
                ->where('type', $type)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->update(['used_at' => now()]);

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            OtpCode::create([
                'user_id' => $user->id,
                'nim' => $nim,
                'email' => $email,
                'code' => $this->hash($code),
                'type' => $type,
                'expires_at' => now()->addMinutes($ttlMinutes),
            ]);

            return $code;
        });
    }

    /**
     * Atomically validate and consume an active OTP inside a DB transaction using constant-time comparison.
     */
    public function verify(User $user, string $email, string $type, string $plainCode, int $maxAttempts = 5): string
    {
        $providedHash = $this->hash($plainCode);

        return DB::transaction(function () use ($user, $email, $type, $providedHash, $maxAttempts): string {
            $recentOtp = OtpCode::where('user_id', $user->id)
                ->where('email', $email)
                ->where('type', $type)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $recentOtp) {
                return 'invalid';
            }

            if (! $recentOtp->expires_at || $recentOtp->expires_at->isPast()) {
                $recentOtp->update(['used_at' => now()]);

                return 'expired';
            }

            if ((int) $recentOtp->attempts >= $maxAttempts) {
                OtpCode::where('user_id', $user->id)
                    ->where('email', $email)
                    ->where('type', $type)
                    ->whereNull('used_at')
                    ->update(['used_at' => now()]);

                return 'locked';
            }

            if (! hash_equals((string) $recentOtp->code, $providedHash)) {
                $recentOtp->increment('attempts');

                if ((int) $recentOtp->attempts >= $maxAttempts) {
                    OtpCode::where('user_id', $user->id)
                        ->where('email', $email)
                        ->where('type', $type)
                        ->whereNull('used_at')
                        ->update(['used_at' => now()]);

                    return 'locked';
                }

                return 'invalid';
            }

            $recentOtp->update(['used_at' => now()]);

            return 'verified';
        });
    }

    public function hash(string $plainCode): string
    {
        return hash_hmac('sha256', $plainCode, (string) config('app.key'));
    }

    public function invalidateActive(User $user, string $email, string $type): void
    {
        OtpCode::where('user_id', $user->id)
            ->where('email', $email)
            ->where('type', $type)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
    }
}
