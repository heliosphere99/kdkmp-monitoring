<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $installed = file_exists(storage_path('installed.lock')) || file_exists(public_path('installed.lock'));

        if (! $installed && ! $request->is('install*')) {
            return redirect()->route('install.index');
        }

        return $next($request);
    }
}
