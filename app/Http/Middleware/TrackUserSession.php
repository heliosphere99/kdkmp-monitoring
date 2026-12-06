<?php

namespace App\Http\Middleware;

use App\Services\SessionMonitorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserSession
{
    public function __construct(private SessionMonitorService $monitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && ! $request->is('install*')) {
            $user = Auth::user();
            if (! $user->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->with('error', 'Akun Anda telah dinonaktifkan oleh Manajer.');
            }

            $session = $this->monitor->recordHeartbeat($user, $request);
            if ($session && $session->force_logout) {
                $session->delete();
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->with('warning', 'Sesi Anda telah diputus oleh Manajer.');
            }
        }

        return $next($request);
    }
}
