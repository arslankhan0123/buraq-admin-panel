<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        // One Gate per permission key ("users.view", "companies.edit", ...). Admins pass all of them.
        foreach (User::allPermissions() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }
    }
}
