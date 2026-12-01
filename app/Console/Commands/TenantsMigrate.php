<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;
use Throwable;

class TenantsMigrate extends Command
{
    protected $signature = 'tenants:migrate {--tenant=* : Only these tenant IDs or slugs} {--fresh : Drop all tables first (destroys data)}';

    protected $description = 'Create (if missing) and migrate every tenant database';

    public function handle(TenantDatabaseManager $databases): int
    {
        if ($this->option('fresh') && ! $this->confirm('This will wipe tenant data. Continue?')) {
            return self::FAILURE;
        }

        $filter = $this->option('tenant');
        $tenants = Tenant::query()
            ->when($filter, fn ($q) => $q->whereIn('id', $filter)->orWhereIn('slug', $filter))
            ->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            $this->components->task("{$tenant->name} ({$tenant->database})", function () use ($databases, $tenant, &$failed) {
                try {
                    $databases->createDatabase($tenant);
                    $databases->migrate($tenant, (bool) $this->option('fresh'));

                    return true;
                } catch (Throwable $e) {
                    $failed++;
                    $this->components->error($e->getMessage());

                    return false;
                }
            });
        }

        $this->components->info($tenants->count().' tenant(s) processed, '.$failed.' failed.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
