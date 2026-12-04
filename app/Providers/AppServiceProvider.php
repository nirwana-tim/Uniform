<?php

namespace App\Providers;

use App\Models\Entitlement;
use App\Models\SmtpSetting;
use App\Models\StudentLevel;
use App\Models\StudyProgram;
use App\Policies\EntitlementPolicy;
use App\Services\MailSettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureRateLimiting();

        $proxies = config('trustproxies.proxies');
        if (in_array('*', $proxies, true) || in_array('**', $proxies, true)) {
            TrustProxies::at('*');
        } elseif ($proxies !== []) {
            TrustProxies::at($proxies);
        }

        Route::bind('study_program', fn (string $value) => StudyProgram::findOrFail($value));

        Gate::policy(Entitlement::class, EntitlementPolicy::class);

        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        Queue::before(function () {
            try {
                if ($config = SmtpSetting::getActiveConfigArray()) {
                    MailSettingsService::apply($config);
                    Mail::forgetMailers();
                }
            } catch (\Throwable) {
                // Keep worker resilient if DB/config unavailable
            }
        });

        View::composer([
            'finance.size-events.create',
            'finance.size-events.edit',
            'distribution.entitlement.edit',
            'distribution.entitlement.create',
            'distribution.distribution-schedule.edit',
            'distribution.distribution-schedule.create',
            'master.student-level.index',
            'master.student.create',
            'master.student.edit',
        ], function ($view) {
            $view->with('studentLevels', StudentLevel::orderBy('kode')->get());
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('web', function (Request $request) {
            if ($this->routeHasSpecificThrottle($request)) {
                return Limit::none();
            }

            $isRead = $request->isMethodSafe();
            $actorKey = $this->resolveActorKey($request);

            if ($request->user()) {
                return $isRead
                    ? Limit::perMinute(300)->by("web:read:{$actorKey}")
                    : Limit::perMinute(120)->by("web:write:{$actorKey}");
            }

            return $isRead
                ? Limit::perMinute(180)->by("web:read:{$actorKey}")
                : Limit::perMinute(60)->by("web:write:{$actorKey}");
        });

        RateLimiter::for('operational', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(180)->by("ops:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('export', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(60)->by("export:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('heavy-action', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(30)->by("heavy:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('mail-otp', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(5)->by("mail-otp:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('mail-resend', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(30)->by("mail-resend:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('mail-bulk', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(5)->by("mail-bulk:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = Str::transliterate(Str::lower((string) ($request->input('email') ?: $request->input('login', ''))));
            $deviceKey = $this->resolveGuestDeviceKey($request);

            return [
                Limit::perMinute(10)->by("login:acct:{$identifier}|ip:".$request->ip()),
                Limit::perMinute(25)->by("login:dev:{$deviceKey}"),
                Limit::perMinute(600)->by('login:ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $identifier = Str::transliterate(Str::lower((string) ($request->input('email') ?: $request->input('login', ''))));
            $routeKey = $this->resolveRouteKey($request);
            $deviceKey = $this->resolveGuestDeviceKey($request);

            return [
                Limit::perMinute(3)->by("pwreset:{$routeKey}:acct:{$identifier}|ip:".$request->ip()),
                Limit::perMinute(10)->by("pwreset:{$routeKey}:dev:{$deviceKey}"),
                Limit::perMinute(120)->by("pwreset:{$routeKey}:ip:".$request->ip()),
            ];
        });

        RateLimiter::for('auth-sensitive', function (Request $request) {
            $routeKey = $this->resolveRouteKey($request);
            $actorKey = $this->resolveActorKey($request);

            return Limit::perMinute(10)->by("auth:{$routeKey}:{$actorKey}");
        });
    }

    private function routeHasSpecificThrottle(Request $request): bool
    {
        $middlewares = $request->route()?->gatherMiddleware() ?? [];

        foreach ($middlewares as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (
                (str_starts_with($middleware, 'throttle:') && $middleware !== 'throttle:web') ||
                (str_starts_with($middleware, ThrottleRequests::class.':') && $middleware !== ThrottleRequests::class.':web')
            ) {
                return true;
            }
        }

        return false;
    }

    private function resolveRouteKey(Request $request): string
    {
        return $request->route()?->getName() ?: ($request->method().':'.$request->path());
    }

    private function resolveActorKey(Request $request): string
    {
        $user = $request->user();

        if ($user) {
            $email = Str::lower((string) $user->email);

            return "user:{$user->id}:{$email}|ip:".$request->ip();
        }

        return $this->resolveGuestDeviceKey($request);
    }

    private function resolveGuestDeviceKey(Request $request): string
    {
        $sessionId = $request->hasSession() ? $request->session()->getId() : '';
        $userAgent = (string) $request->userAgent();
        $deviceHash = substr(sha1($sessionId.'|'.$userAgent), 0, 16);

        return 'guest:ip:'.$request->ip().'|dev:'.$deviceHash;
    }
}
