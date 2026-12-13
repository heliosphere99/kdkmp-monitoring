<?php

namespace App\Http\Middleware;

use App\Services\NetworkAuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserPresence
{
    public function __construct(protected NetworkAuditService $networkAudit)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            $lastSeen = $user->last_seen_at;

            if (!$lastSeen || $lastSeen->lte(now()->subSeconds(60))) {
                $audit = $this->networkAudit->inspectRequest($request);

                $user->forceFill([
                    'last_seen_at' => now('Asia/Jakarta'),
                    'last_ip' => $audit['ip_address'],
                    'last_isp' => $audit['isp_name'],
                    'last_device' => $audit['device_info'],
                ])->saveQuietly();
            }
        }

        return $next($request);
    }
}
