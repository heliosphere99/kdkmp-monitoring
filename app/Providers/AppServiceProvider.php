<?php

namespace App\Providers;

use App\Services\DynamicConfigService;
use Illuminate\Pagination\Paginator;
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
    }
}
