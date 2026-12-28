<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\CheckModulePermission;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureManager;
use App\Http\Middleware\EnsurePublicPortalEnabled;
use App\Http\Middleware\HandleModalAjaxResponse;
use App\Http\Middleware\RedirectIfInstalled;
use App\Http\Middleware\TrackUserPresence;
use App\Http\Middleware\TrackUserSession;
use App\Services\SecuritySanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::match(['GET', 'HEAD'], '/ping', function () {
                return response()->noContent(204, [
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                ]);
            })->name('ping');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureInstalled::class,
            CheckMaintenanceMode::class,
            TrackUserSession::class,
            TrackUserPresence::class,
            HandleModalAjaxResponse::class,
        ]);

        $middleware->alias([
            'installed.redirect' => RedirectIfInstalled::class,
            'module' => CheckModulePermission::class,
            'manager' => EnsureManager::class,
            'portal.active' => EnsurePublicPortalEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            if ($request->expectsJson() || $request->header('X-Kdkmp-Modal-Ajax')) {
                $fallback = $e instanceof QueryException
                    ? 'Terjadi gangguan akses atau integritas data pada basis data. Pastikan data belum pernah digunakan atau coba lagi.'
                    : 'Terjadi kesalahan pemrosesan pada server. Silakan coba beberapa saat lagi.';

                return response()->json([
                    'message' => SecuritySanitizer::friendlyError($e, $fallback),
                ], 500);
            }

            return null;
        });
    })->create();
