<?php

namespace App\Providers;

use App\Models\Entitlement;
use App\Models\StudentLevel;
use App\Models\StudyProgram;
use App\Policies\EntitlementPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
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
            return $request->user()
                ? Limit::perMinute(300)->by('web:user:'.$request->user()->id)
                : Limit::perMinute(120)->by('web:ip:'.$request->ip());
        });

        RateLimiter::for('operational', function (Request $request) {
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());
            $actorKey = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(180)->by("ops:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('heavy-action', function (Request $request) {
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());
            $actorKey = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by("heavy:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('mail-otp', function (Request $request) {
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());
            $actorKey = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by("mail-otp:{$routeKey}:{$actorKey}");
        });

        RateLimiter::for('mail-resend', function (Request $request) {
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());
            $actorKey = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by("mail-resend:{$routeKey}:{$actorKey}");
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
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());

            return [
                Limit::perMinute(3)->by("pwreset:{$routeKey}:acct:{$identifier}|".$request->ip()),
                Limit::perMinute(30)->by("pwreset:{$routeKey}:ip:".$request->ip()),
            ];
        });

        RateLimiter::for('auth-sensitive', function (Request $request) {
            $routeKey = $request->route()?->getName() ?: ($request->method().':'.$request->path());
            $actorKey = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by("auth:{$routeKey}:{$actorKey}");
        });
    }
}
