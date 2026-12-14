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
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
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
        //
    })->create();
