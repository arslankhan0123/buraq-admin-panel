<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantScoped\UserLocation;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;
use Throwable;

class LocationsPrune extends Command
{
    protected $signature = 'locations:prune {--days=30 : Delete location history older than this many days}';

    protected $description = 'Delete old location history from every tenant database';

    public function handle(TenantDatabaseManager $databases): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $deleted = 0;

        foreach (Tenant::all() as $tenant) {
            try {
                $deleted += $databases->run($tenant, fn () => UserLocation::where('recorded_at', '<', $cutoff)->delete());
            } catch (Throwable $e) {
                $this->components->warn("{$tenant->name}: {$e->getMessage()}");
            }
        }

        $this->components->info("Deleted {$deleted} old location record(s).");

        return self::SUCCESS;
    }
}
