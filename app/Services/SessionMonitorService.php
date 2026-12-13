<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Http\Request;

class SessionMonitorService
{
    public function recordHeartbeat(User $user, Request $request, ?string $pageTitle = null, ?string $networkType = null): ?UserSession
    {
        $sessionId = $request->session()->getId();
        if (! $sessionId) {
            return null;
        }

        $ua = (string) $request->userAgent();
        [$device, $os, $browser] = $this->parseUserAgent($ua);

        $existing = UserSession::where('session_id', $sessionId)->first();
        if ($existing && $existing->force_logout) {
            return $existing;
        }

        $audit = app(NetworkAuditService::class)->inspectRequest($request);

        return UserSession::updateOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'current_url' => $request->input('current_url', $request->fullUrl()),
                'current_page_title' => $pageTitle ?: $request->input('page_title', $existing?->current_page_title ?? 'Beranda'),
                'ip_address' => $audit['ip_address'],
                'isp_name' => $audit['isp_name'],
                'connection_type' => $audit['connection_type'],
                'device_type' => $device,
                'os_name' => $os,
                'browser_name' => $browser,
                'network_type' => $networkType ?: $request->input('network_type', $existing?->network_type ?? $audit['connection_type']),
                'last_heartbeat_at' => now(),
                'force_logout' => false,
            ]
        );
    }

    public function getOnlineSessions(int $minutesThreshold = 5)
    {
        return UserSession::with('user')
            ->where('force_logout', false)
            ->where('last_heartbeat_at', '>=', now()->subMinutes($minutesThreshold))
            ->orderByDesc('last_heartbeat_at')
            ->get();
    }

    private function parseUserAgent(string $ua): array
    {
        $device = 'Desktop';
        if (preg_match('/iPad|Tablet/i', $ua)) {
            $device = 'Tablet';
        } elseif (preg_match('/Mobile|Android|iPhone/i', $ua)) {
            $device = 'HP / Mobile';
        }

        $os = 'Lainnya';
        if (str_contains($ua, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) {
            $os = 'iOS';
        } elseif (str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        $browser = 'Browser';
        if (str_contains($ua, 'Edg')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'Chrome') && ! str_contains($ua, 'Edg')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'Firefox')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Safari') && ! str_contains($ua, 'Chrome')) {
            $browser = 'Safari';
        }

        return [$device, $os, $browser];
    }
}
