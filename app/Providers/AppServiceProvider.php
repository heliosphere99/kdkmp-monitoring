<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use App\Services\NetworkAuditService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DynamicConfigService::class, fn () => new DynamicConfigService());
    }

    public function boot(DynamicConfigService $dynamicConfig): void
    {
        Paginator::defaultView('vendor.pagination.simkopdes');
        Paginator::defaultSimpleView('vendor.pagination.simkopdes');

        if (! $this->app->runningInConsole() || file_exists(storage_path('installed.lock')) || file_exists(public_path('installed.lock'))) {
            $dynamicConfig->applyRuntimeConfig();
        }

        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $audit = app(NetworkAuditService::class)->inspectRequest();
            $now = now('Asia/Jakarta');

            $event->user->forceFill([
                'last_login_at' => $now,
                'last_seen_at' => $now,
                'last_ip' => $audit['ip_address'],
                'last_isp' => $audit['isp_name'],
                'last_device' => $audit['device_info'],
            ])->saveQuietly();

            ActivityLogger::log(
                'LOGIN',
                'Autentikasi',
                "Login berhasil ke sistem ({$event->user->name})",
                $event->user
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $audit = app(NetworkAuditService::class)->inspectRequest();
            $now = now('Asia/Jakarta');

            $event->user->forceFill([
                'last_logout_at' => $now,
                'last_ip' => $audit['ip_address'],
                'last_isp' => $audit['isp_name'],
                'last_device' => $audit['device_info'],
            ])->saveQuietly();

            ActivityLogger::log(
                'LOGOUT',
                'Autentikasi',
                "Logout dari sistem ({$event->user->name})",
                $event->user
            );
        });
    }
}
