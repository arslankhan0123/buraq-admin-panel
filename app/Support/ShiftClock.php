<?php

namespace App\Support;

use App\Models\CrewShift;
use App\Models\ShiftAttendance;
use Carbon\CarbonInterface;

/** The clock-in / clock-out rules of a shift, and what the app should show for it. */
class ShiftClock
{
    /** A user may clock in this many minutes before the shift starts, not earlier. */
    public const EARLY_MINUTES = 15;

    /** How close (in metres) the user must be to a site of the shift to clock in or out. */
    public const SITE_RADIUS_METERS = 100;

    public static function opensAt(CrewShift $shift): CarbonInterface
    {
        return $shift->startAt()->subMinutes(self::EARLY_MINUTES);
    }

    /**
     * What the app shows for one shift of one user.
     *
     * status:      not_clocked_in | clocked_in | completed | missed (the shift ended and nobody clocked in)
     * next_action: clock_in | clock_out | completed | null (missed)
     *
     * @return array<string, mixed>
     */
    public static function state(CrewShift $shift, ?ShiftAttendance $attendance, CarbonInterface $now): array
    {
        $opens = self::opensAt($shift);
        $ended = $now->greaterThanOrEqualTo($shift->endAt());

        if ($attendance && $attendance->clock_out_at) {
            $status = 'completed'; $action = 'completed'; $message = 'Completed';
        } elseif ($attendance) {
            $status = 'clocked_in'; $action = 'clock_out'; $message = 'Clock out';
        } elseif ($ended) {
            $status = 'missed'; $action = null; $message = 'Missed: not clocked in';
        } else {
            $status = 'not_clocked_in'; $action = 'clock_in';
            $message = $now->lt($opens) ? 'Clock in opens at '.$opens->format('h:i A') : 'Clock in';
        }

        return [
            'status' => $status,
            'next_action' => $action,
            'message' => $message,
            'can_clock_in' => $status === 'not_clocked_in' && $now->greaterThanOrEqualTo($opens),
            'can_clock_out' => $status === 'clocked_in',
            'clock_in_opens_at' => $opens->toIso8601String(),
            'clock_in_at' => $attendance?->clock_in_at?->copy()->setTimezone($now->getTimezone())->toIso8601String(),
            'clock_out_at' => $attendance?->clock_out_at?->copy()->setTimezone($now->getTimezone())->toIso8601String(),
            'worked_minutes' => $attendance && $attendance->clock_out_at ? $attendance->workedMinutes() : null,
        ];
    }

    /** Why this user cannot clock in right now, or null when they can. @return array{0: string, 1: string}|null [code, message] */
    public static function clockInProblem(CrewShift $shift, CarbonInterface $now): ?array
    {
        if ($now->greaterThanOrEqualTo($shift->endAt())) {
            return ['shift_ended', 'This shift has already ended ('.$shift->endAt()->format('d M, h:i A').'), so you can no longer clock in.'];
        }
        $opens = self::opensAt($shift);
        if ($now->lt($opens)) {
            $mins = (int) ceil($now->diffInSeconds($opens) / 60);

            return ['clock_in_too_early', 'You can clock in only '.self::EARLY_MINUTES.' minutes before the shift starts. This shift starts at '.$shift->startAt()->format('h:i A').' ('.$shift->startAt()->format('d M').'), clock in opens in '.self::humanMinutes($mins).'.'];
        }

        return null;
    }

    /**
     * The sites of a shift that have coordinates: the site of a site-type shift, or the sites of the
     * runsheet tours planned for the day the shift starts on.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Site>
     */
    public static function sites(CrewShift $shift)
    {
        $shift->loadMissing(['site', 'runsheet.entries.site']);
        $day = (int) $shift->startAt()->dayOfWeekIso;
        $sites = $shift->runsheet
            ? $shift->runsheet->entries->where('day_of_week', $day)->pluck('site')
            : collect([$shift->site]);

        return $sites->filter(fn ($s) => $s && $s->hasCoordinates())->unique('id')->values();
    }

    /** Distance in metres between two points (haversine). */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * Null when the user is within the radius of one of the shift's sites. When none of the shift's
     * sites has coordinates yet there is nothing to check against, so it is allowed.
     *
     * @return array{0:string,1:string}|null [code, message]
     */
    public static function locationProblem(CrewShift $shift, float $lat, float $lng, string $action = 'clock in'): ?array
    {
        $sites = self::sites($shift);
        if ($sites->isEmpty()) {
            return null;
        }
        $nearest = $sites->map(fn ($s) => ['site' => $s, 'm' => self::distanceMeters($lat, $lng, $s->latitude, $s->longitude)])->sortBy('m')->first();
        if ($nearest['m'] <= self::SITE_RADIUS_METERS) {
            return null;
        }

        return ['outside_site_radius', 'You are '.number_format(round($nearest['m'])).' m away from '.$nearest['site']->name.'. You must be within '.self::SITE_RADIUS_METERS.' m of the site to '.$action.'.'];
    }

    public static function humanMinutes(int $mins): string
    {
        if ($mins < 60) {
            return $mins.' '.($mins === 1 ? 'minute' : 'minutes');
        }

        return intdiv($mins, 60).'h'.($mins % 60 ? ' '.($mins % 60).'m' : '');
    }
}
