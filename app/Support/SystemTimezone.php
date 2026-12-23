<?php

namespace App\Support;

use App\Models\Setting;
use DateTimeZone;

/**
 * The timezone the whole system runs in (web pages, shift schedules, API times).
 * What is saved in Settings → Timezone wins; without it APP_TIMEZONE from .env is used,
 * and without that America/Edmonton.
 */
class SystemTimezone
{
    public const DEFAULT = 'America/Edmonton';
    public const KEY = 'timezone';

    public static function isValid(?string $tz): bool
    {
        return filled($tz) && in_array($tz, DateTimeZone::listIdentifiers(), true);
    }

    /** The default used when nothing is saved: APP_TIMEZONE, else America/Edmonton. */
    public static function envDefault(): string
    {
        // config('app.timezone') comes from APP_TIMEZONE (config/app.php) and works with a cached config too.
        // It is read once, before apply() overwrites it with the saved value.
        self::$base ??= self::isValid(config('app.timezone')) ? config('app.timezone') : self::DEFAULT;

        return self::$base;
    }

    private static ?string $base = null;

    public static function saved(): ?string
    {
        try {
            $tz = Setting::get(self::KEY);
        } catch (\Throwable) {
            return null; // settings table not there yet (fresh install, migrating)
        }

        return self::isValid($tz) ? $tz : null;
    }

    public static function current(): string
    {
        return self::saved() ?? self::envDefault();
    }

    public static function apply(?string $tz = null): void
    {
        $tz ??= self::current();
        self::envDefault(); // remember the .env default before it is replaced
        config(['app.timezone' => $tz]);
        date_default_timezone_set($tz);
    }

    /** @return list<array{id: string, label: string}> every timezone with its current UTC offset, e.g. "America/Edmonton (-07:00 GMT)" */
    public static function options(): array
    {
        $now = new \DateTimeImmutable('now', new DateTimeZone('UTC'));

        return array_map(function (string $id) use ($now) {
            $offset = (new DateTimeZone($id))->getOffset($now);
            $sign = $offset < 0 ? '-' : '+';
            $abs = abs($offset);

            return ['id' => $id, 'label' => sprintf('%s (%s%02d:%02d GMT)', $id, $sign, intdiv($abs, 3600), intdiv($abs % 3600, 60))];
        }, DateTimeZone::listIdentifiers());
    }
}
