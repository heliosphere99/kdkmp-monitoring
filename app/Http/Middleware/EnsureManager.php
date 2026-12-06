<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active || ! $user->isManager()) {
            abort(403, 'Akses ditolak. Fitur ini eksklusif hanya untuk Manajer.');
        }

        return $next($request);
    }
}
