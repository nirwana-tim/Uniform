<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'password.changed' => EnsurePasswordChanged::class,
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            ThrottleRequests::using('web'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReportDuplicates();

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->expectsJson()) {
                if ($e instanceof ThrottleRequestsException) {
                    return response()->json([
                        'error' => 'Terlalu banyak permintaan',
                        'message' => 'Silakan tunggu beberapa saat sebelum mencoba lagi.',
                    ], 429, $e->getHeaders());
                }

                if ($e instanceof UnauthorizedException) {
                    return response()->json([
                        'error' => 'Akses ditolak',
                        'message' => 'Anda tidak memiliki hak akses ke halaman ini.',
                    ], 403);
                }

                if (
                    $e instanceof ValidationException ||
                    $e instanceof AuthenticationException ||
                    $e instanceof AuthorizationException ||
                    $e instanceof TokenMismatchException ||
                    $e instanceof HttpExceptionInterface
                ) {
                    return null;
                }

                return response()->json([
                    'error' => 'Terjadi kesalahan server',
                    'message' => config('app.debug') ? $e->getMessage() : null,
                ], 500);
            }

            if ($e instanceof ThrottleRequestsException) {
                return response()->view('errors.429', [], 429, $e->getHeaders());
            }

            if ($e instanceof NotFoundHttpException) {
                return response()->view('errors.404', [], 404);
            }

            if ($e instanceof UnauthorizedException) {
                return response()->view('errors.403', ['message' => 'Anda tidak memiliki hak akses ke halaman ini.'], 403);
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                return response()->view('errors.403', ['message' => $e->getMessage() ?: 'Anda tidak memiliki hak akses ke halaman ini.'], 403);
            }

            if ($e instanceof TokenMismatchException || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419)) {
                $previous = url()->previous();
                $fallback = auth()->check() ? route('dashboard') : route('login');
                $target = ($previous && $previous !== url()->current()) ? $previous : $fallback;

                return redirect($target)->with('error', 'Sesi Anda telah berakhir. Silakan coba lagi.');
            }
        });
    })->create();
