<?php

namespace App\Providers;

use App\Models\User;
use App\Support\SystemTimezone;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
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

        // The system timezone saved in Settings → Timezone (else APP_TIMEZONE, else America/Edmonton).
        SystemTimezone::apply();

        // Commands that wipe or roll back the database (migrate:fresh, migrate:refresh, migrate:reset,
        // migrate:rollback, db:wipe) are blocked, so live data can't be lost by a slip of the keyboard.
        // Automated tests build their own throw-away database and are exempt. To run one on purpose,
        // set ALLOW_DESTRUCTIVE_DB_COMMANDS=true in .env for that moment and remove it again.
        DB::prohibitDestructiveCommands(! $this->app->runningUnitTests() && ! env('ALLOW_DESTRUCTIVE_DB_COMMANDS', false));

        // One Gate per permission key ("users.view", "companies.edit", ...). Admins pass all of them.
        foreach (User::allPermissions() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

    }
}
