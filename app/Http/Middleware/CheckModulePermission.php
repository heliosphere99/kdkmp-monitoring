<?php

namespace App\Http\Middleware;

use App\Services\AccessControlService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModulePermission
{
    public function __construct(private AccessControlService $access) {}

    public function handle(Request $request, Closure $next, string $moduleKey, string $ability = 'can_view'): Response
    {
        $user = $request->user();
        if (! $user || ! $this->access->can($user, $moduleKey, $ability)) {
            abort(403, 'Anda tidak memiliki hak akses untuk fitur ini.');
        }

        return $next($request);
    }
}
