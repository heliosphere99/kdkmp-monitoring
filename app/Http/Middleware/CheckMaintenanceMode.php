<?php

namespace App\Http\Middleware;

use App\Services\DynamicConfigService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckMaintenanceMode
{
    public function __construct(private DynamicConfigService $configService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! file_exists(storage_path('installed.lock')) && ! file_exists(public_path('installed.lock'))) {
            return $next($request);
        }

        if ($request->is('install*') || $request->is('login') || $request->is('logout') || $request->is('maintenance-bypass*')) {
            return $next($request);
        }

        $isMaintenance = $this->configService->get('maintenance_mode', '0') === '1';
        if (! $isMaintenance) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->isManager()) {
            return $next($request);
        }

        $bypassToken = (string) $this->configService->get('maintenance_bypass_token', '');
        if ($bypassToken !== '' && $request->cookie('kdkmp_bypass') === $bypassToken) {
            return $next($request);
        }

        return response()->view('errors.503', [
            'message' => $this->configService->get('maintenance_message'),
        ], 503);
    }
}
