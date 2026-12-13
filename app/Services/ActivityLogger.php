<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\Request;

class ActivityLogger
{
    public static function log(
        string $action,
        string $module,
        string $description,
        ?User $user = null,
        ?Request $request = null
    ): ?UserActivityLog {
        try {
            $resolvedUser = $user ?? auth()->user();
            $audit = app(NetworkAuditService::class)->inspectRequest($request);

            return UserActivityLog::create([
                'user_id' => $resolvedUser?->id,
                'action' => $action,
                'module' => $module,
                'description' => $description,
                'ip_address' => $audit['ip_address'],
                'isp_name' => $audit['isp_name'],
                'connection_type' => $audit['connection_type'],
                'device_info' => $audit['device_info'],
                'user_agent' => $audit['user_agent'],
                'created_at' => now('Asia/Jakarta'),
            ]);
        } catch (\Throwable) {
            return null;
        }
    }
}
