<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Creates, migrates, connects to and drops tenant databases.
 *
 * Works with MySQL/MariaDB, PostgreSQL and SQLite (one file per tenant).
 */
class TenantDatabaseManager
{
    public const CONNECTION = 'tenant';

    protected ?Tenant $current = null;

    public function templateConnection(): string
    {
        return config('tenancy.template_connection');
    }

    public function driver(): string
    {
        return config('database.connections.'.$this->templateConnection().'.driver');
    }

    /** Builds a safe database name for a tenant slug. */
    public function databaseNameFor(string $slug): string
    {
        $name = config('tenancy.database_prefix').preg_replace('/[^a-z0-9_]/', '_', strtolower($slug));

        return substr($name, 0, 60);
    }

    /** The value used as the "database" key of the tenant connection. */
    protected function databaseTarget(Tenant $tenant): string
    {
        if ($this->driver() === 'sqlite') {
            return rtrim(config('tenancy.sqlite_path'), '/').'/'.$tenant->database.'.sqlite';
        }

        return $tenant->database;
    }

    /** Creates the database and runs the tenant migrations. */
    public function provision(Tenant $tenant): void
    {
        $this->createDatabase($tenant);
        $this->migrate($tenant);
    }

    public function createDatabase(Tenant $tenant): void
    {
        $name = $tenant->database;

        if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException("Invalid tenant database name [{$name}].");
        }

        switch ($this->driver()) {
            case 'sqlite':
                File::ensureDirectoryExists(config('tenancy.sqlite_path'));
                $path = $this->databaseTarget($tenant);
                if (! File::exists($path)) {
                    File::put($path, '');
                }
                break;

            case 'mysql':
            case 'mariadb':
                $conn = DB::connection($this->templateConnection());
                $charset = $conn->getConfig('charset') ?: 'utf8mb4';
                $collation = $conn->getConfig('collation') ?: 'utf8mb4_unicode_ci';
                $conn->statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET {$charset} COLLATE {$collation}");
                break;

            case 'pgsql':
                $conn = DB::connection($this->templateConnection());
                $exists = $conn->selectOne('SELECT 1 AS ok FROM pg_database WHERE datname = ?', [$name]);
                if (! $exists) {
                    $conn->statement("CREATE DATABASE \"{$name}\"");
                }
                break;

            default:
                throw new RuntimeException('Unsupported tenant database driver ['.$this->driver().'].');
        }
    }

    public function dropDatabase(Tenant $tenant): void
    {
        $name = $tenant->database;

        if ($this->current?->is($tenant)) {
            $this->disconnect();
        }

        switch ($this->driver()) {
            case 'sqlite':
                File::delete($this->databaseTarget($tenant));
                break;
            case 'mysql':
            case 'mariadb':
                DB::connection($this->templateConnection())->statement("DROP DATABASE IF EXISTS `{$name}`");
                break;
            case 'pgsql':
                DB::connection($this->templateConnection())->statement("DROP DATABASE IF EXISTS \"{$name}\"");
                break;
        }
    }

    public function migrate(Tenant $tenant, bool $fresh = false): int
    {
        return $this->run($tenant, function () use ($fresh) {
            return Artisan::call($fresh ? 'migrate:fresh' : 'migrate', [
                '--database' => self::CONNECTION,
                '--path' => config('tenancy.migrations_path'),
                '--force' => true,
            ]);
        });
    }

    /** Points the "tenant" connection at the given tenant's database. */
    public function connect(Tenant $tenant): void
    {
        $config = config('database.connections.'.$this->templateConnection());
        $config['database'] = $this->databaseTarget($tenant);

        config(['database.connections.'.self::CONNECTION => $config]);
        DB::purge(self::CONNECTION);

        $this->current = $tenant;
        app()->instance('currentTenant', $tenant);
    }

    public function disconnect(): void
    {
        DB::purge(self::CONNECTION);
        $this->current = null;
        app()->forgetInstance('currentTenant');
    }

    public function current(): ?Tenant
    {
        return $this->current;
    }

    /**
     * Runs a callback against a tenant's database and restores the
     * previously connected tenant afterwards.
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->current;
        $this->connect($tenant);

        try {
            return $callback($tenant);
        } finally {
            $previous ? $this->connect($previous) : $this->disconnect();
        }
    }
}
