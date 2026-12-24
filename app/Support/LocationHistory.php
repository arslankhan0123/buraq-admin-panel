<?php

namespace App\Support;

use App\Models\UserLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Turns saved location points into what the history map shows: a path and a list of stops per user. */
class LocationHistory
{
    /** Without a point for this long the path is broken instead of drawn straight across the gap. */
    public const GAP_MINUTES = 30;

    /** Staying within the site radius of one place for this long is a stop. */
    protected const STOP_MINUTES = 5;

    /** Steps shorter than this are GPS noise, not movement. */
    protected const MIN_STEP_METERS = 10;

    /** At most this many points per user go to the browser. */
    protected const MAX_POINTS = 3000;

    /**
     * @param  Builder<UserLocation>  $query
     * @param  array<int, string>  $sites  id => name of the sites the viewer may see
     * @return array<int, array<string, mixed>> user id => path, stops, distance_m, points, from, to, shift_ids
     */
    public static function build(Builder $query, array $sites): array
    {
        $users = [];
        $rows = $query->toBase()->orderBy('user_id')->orderBy('recorded_at')->orderBy('id')
            ->select(['user_id', 'shift_id', 'site_id', 'status', 'latitude', 'longitude', 'recorded_at']);

        foreach ($rows->cursor() as $r) {
            $p = ['lat' => (float) $r->latitude, 'lng' => (float) $r->longitude, 'at' => strtotime($r->recorded_at), 'site' => $r->site_id, 'status' => $r->status, 'shift' => $r->shift_id];
            $u = &$users[$r->user_id];
            $u ??= ['lines' => [], 'groups' => [], 'distance' => 0.0, 'points' => 0, 'first' => $p['at'], 'last' => null, 'kept' => null, 'shifts' => []];
            $gap = $u['last'] !== null && $p['at'] - $u['last'] > self::GAP_MINUTES * 60;

            if ($p['shift']) {
                $u['shifts'][$p['shift']] = true;
            }

            // Path: a new line after a gap, else the next point when the user really moved
            $moved = $u['kept'] ? self::meters($u['kept'], $p) : 0;
            if (! $u['kept'] || $gap) {
                $u['lines'][] = [[$p['lat'], $p['lng'], $p['at']]];
                $u['kept'] = $p;
            } elseif ($moved >= self::MIN_STEP_METERS) {
                $u['lines'][count($u['lines']) - 1][] = [$p['lat'], $p['lng'], $p['at']];
                $u['distance'] += $moved;
                $u['kept'] = $p;
            }

            // Groups: points at the same site, or around the same place
            $last = count($u['groups']) - 1;
            $g = $last >= 0 ? $u['groups'][$last] : null;
            if ($g && ! $gap && $g['status'] === $p['status'] && $g['shift'] === $p['shift'] && $g['site'] === $p['site']
                && ($p['site'] || self::meters($g, $p) <= ShiftClock::SITE_RADIUS_METERS)) {
                $u['groups'][$last]['to'] = $p['at'];
            } else {
                $u['groups'][] = ['lat' => $p['lat'], 'lng' => $p['lng'], 'site' => $p['site'], 'status' => $p['status'], 'shift' => $p['shift'], 'from' => $p['at'], 'to' => $p['at'], 'gap' => $gap];
            }

            $u['points']++;
            $u['last'] = $p['at'];
            unset($u);
        }

        return array_map(fn ($u) => [
            'path' => self::thin($u['lines']),
            'stops' => self::stops($u['groups'], $sites),
            'distance_m' => (int) round($u['distance']),
            'points' => $u['points'],
            'from' => self::label($u['first']),
            'to' => self::label($u['last']),
            'shift_ids' => array_keys($u['shifts']),
        ], $users);
    }

    /** Sites and real stops stay; the short bits in between become one "On the way" line. */
    protected static function stops(array $groups, array $sites): array
    {
        $out = [];
        foreach ($groups as $g) {
            $type = $g['site'] ? 'site' : ($g['to'] - $g['from'] >= self::STOP_MINUTES * 60 ? 'stop' : 'move');
            $last = count($out) - 1;
            if ($type === 'move' && $last >= 0 && $out[$last]['type'] === 'move' && ! $g['gap'] && $out[$last]['status'] === $g['status'] && $out[$last]['shift_id'] === $g['shift']) {
                $out[$last]['end'] = $g['to'];

                continue;
            }
            $out[] = ['type' => $type, 'place' => match ($type) {
                'site' => $sites[$g['site']] ?? 'A site', 'stop' => 'Stopped here', default => 'On the way',
            }, 'status' => $g['status'], 'shift_id' => $g['shift'], 'lat' => $g['lat'], 'lng' => $g['lng'], 'start' => $g['from'], 'end' => $g['to']];
        }

        return array_map(fn ($s) => [
            'type' => $s['type'], 'place' => $s['place'], 'status' => $s['status'], 'shift_id' => $s['shift_id'], 'lat' => $s['lat'], 'lng' => $s['lng'],
            'day' => Carbon::createFromTimestamp($s['start'], config('app.timezone'))->format('D, d M Y'),
            'from' => self::time($s['start']), 'to' => self::time($s['end']), 'minutes' => intdiv($s['end'] - $s['start'], 60),
        ], $out);
    }

    /** Keeps the shape of a very long path with fewer points; the ends of every line stay. */
    protected static function thin(array $lines): array
    {
        $step = (int) ceil(array_sum(array_map('count', $lines)) / self::MAX_POINTS);

        return array_map(fn ($line) => array_map(
            fn ($p) => [$p[0], $p[1], self::label($p[2])],
            $step <= 1 ? $line : array_values(array_filter($line, fn ($i) => $i % $step === 0 || $i === count($line) - 1, ARRAY_FILTER_USE_KEY)),
        ), $lines);
    }

    protected static function meters(array $a, array $b): float
    {
        return ShiftClock::distanceMeters($a['lat'], $a['lng'], $b['lat'], $b['lng']);
    }

    protected static function time(int $at): string
    {
        return Carbon::createFromTimestamp($at, config('app.timezone'))->format('g:i A');
    }

    protected static function label(int $at): string
    {
        return Carbon::createFromTimestamp($at, config('app.timezone'))->format('d M, g:i A');
    }
}
