<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicPortalEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (kdkmp_setting('enable_public_portal', '0') !== '1') {
            if ($request->user()) {
                return redirect()->route('dashboard');
            }

            return redirect()->route('login');
        }

        return $next($request);
    }
}
