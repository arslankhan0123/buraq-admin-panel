<?php

namespace App\Providers;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantDatabaseManager::class);
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
    }
}
