<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * The few artisan commands the Settings → Maintenance tab may run.
 * Only what is listed here can be run from the panel; nothing destructive
 * (no migrate:fresh, db:wipe, rollback) is, or ever should be, in this list.
 */
class Maintenance
{
    /** @return array<string, array{title: string, items: array<string, array<string, mixed>>}> */
    public static function groups(): array
    {
        return [
            'clear' => ['title' => 'Clear caches', 'items' => [
                'optimize-clear' => ['label' => 'Clear everything', 'command' => 'optimize:clear', 'hint' => 'Cache, config, routes, views and events in one go. Start here if something looks stale.', 'primary' => true],
                'cache-clear' => ['label' => 'Cache', 'command' => 'cache:clear', 'hint' => 'Application cache.'],
                'config-clear' => ['label' => 'Config', 'command' => 'config:clear', 'hint' => 'Re-reads .env and the config files.'],
                'route-clear' => ['label' => 'Routes', 'command' => 'route:clear', 'hint' => 'Route cache.'],
                'view-clear' => ['label' => 'Views', 'command' => 'view:clear', 'hint' => 'Compiled Blade templates.'],
                'event-clear' => ['label' => 'Events', 'command' => 'event:clear', 'hint' => 'Cached event listeners.'],
            ]],
            'build' => ['title' => 'Optimize (build caches)', 'items' => [
                'optimize' => ['label' => 'Optimize', 'command' => 'optimize', 'hint' => 'Caches config, routes, views and events for speed. Do this on a live server, not while developing.', 'primary' => true],
                'config-cache' => ['label' => 'Cache config', 'command' => 'config:cache', 'hint' => 'After this, changes to .env need "Clear config".'],
                'route-cache' => ['label' => 'Cache routes', 'command' => 'route:cache', 'hint' => 'Route cache.'],
                'view-cache' => ['label' => 'Cache views', 'command' => 'view:cache', 'hint' => 'Pre-compiles every Blade template.'],
                'event-cache' => ['label' => 'Cache events', 'command' => 'event:cache', 'hint' => 'Event listener cache.'],
            ]],
            'database' => ['title' => 'Database', 'items' => [
                'migrate' => ['label' => 'Run migrations', 'command' => 'migrate', 'args' => ['--force' => true], 'hint' => 'Applies new database changes. Never deletes existing data.', 'primary' => true, 'confirm' => 'Run pending migrations now?'],
                'migrate-status' => ['label' => 'Migration status', 'command' => 'migrate:status', 'hint' => 'Shows which migrations have run.'],
            ]],
            'other' => ['title' => 'Other', 'items' => [
                'storage-link' => ['label' => 'Link storage', 'command' => 'storage:link', 'hint' => 'Makes uploaded files reachable (public/storage).'],
                'queue-restart' => ['label' => 'Restart queue workers', 'command' => 'queue:restart', 'hint' => 'Workers pick up new code.'],
                'about' => ['label' => 'App info', 'command' => 'about', 'args' => ['--only' => 'environment'], 'hint' => 'Environment, versions and cache status.'],
            ]],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        foreach (self::groups() as $group) {
            if (isset($group['items'][$key])) {
                return $group['items'][$key];
            }
        }

        return null;
    }

    /** @return array{ok: bool, output: string} */
    public static function run(array $item): array
    {
        try {
            $code = Artisan::call($item['command'], $item['args'] ?? []);
            $output = trim(preg_replace('/\e\[[0-9;]*m/', '', Artisan::output()));

            return ['ok' => $code === 0, 'output' => $output !== '' ? $output : 'Done.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'output' => $e->getMessage()];
        }
    }
}
