<?php

namespace App\Providers;

use App\Models\Entitlement;
use App\Models\StudentLevel;
use App\Models\StudyProgram;
use App\Policies\EntitlementPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Gate;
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

        View::composer([
            'finance.size-events.create',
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

            if ($request->user()) {
                return $isRead
                    ? Limit::perMinute(300)->by('web:read:user:'.$request->user()->id)
                    : Limit::perMinute(120)->by('web:write:user:'.$request->user()->id);
            }

            return $isRead
                ? Limit::perMinute(120)->by('web:read:ip:'.$request->ip())
                : Limit::perMinute(30)->by('web:write:ip:'.$request->ip());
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

            return [
                Limit::perMinute(10)->by('login:acct:'.$identifier.'|'.$request->ip()),
                Limit::perMinute(60)->by('login:ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $identifier = Str::transliterate(Str::lower((string) ($request->input('email') ?: $request->input('login', ''))));
            $routeKey = $this->resolveRouteKey($request);

            return [
                Limit::perMinute(3)->by("pwreset:{$routeKey}:acct:{$identifier}|".$request->ip()),
                Limit::perMinute(30)->by("pwreset:{$routeKey}:ip:".$request->ip()),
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
        return $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();
    }
}
