<?php

namespace App\Support;

use App\Models\Crew;
use App\Models\CrewShift;
use App\Models\ShiftAttendance;
use App\Models\Site;
use App\Models\UserLocation;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves location points and adds to each one what the user was doing at that moment:
 * their crew, the shift, the site they were at and the status. The phone only sends the position;
 * the date and time are always the server's.
 */
class LocationRecorder
{
    /** Someone who forgot to clock out counts as on shift for at most this long after the shift ended. */
    protected const OVERTIME_HOURS = 12;

    /**
     * @param  list<array<string, mixed>>  $points  latitude, longitude and optionally accuracy, speed, heading, battery
     * @param  CarbonInterface|null  $at  the server time of the clock-in or clock-out these points belong to (default now)
     * @return list<UserLocation>
     */
    public static function save(int $userId, array $points, ?CarbonInterface $at = null): array
    {
        $at = Carbon::instance($at ?? now())->setTimezone(config('app.timezone'))->startOfSecond();

        $crewId = Crew::whereHas('users', fn ($q) => $q->whereKey($userId))->value('id');
        $shifts = $crewId ? CrewShift::whereHas('schedule', fn ($q) => $q->where('crew_id', $crewId))
            ->whereBetween('date', [$at->copy()->subDays(2)->toDateString(), $at->copy()->addDay()->toDateString()])->get() : new Collection;
        $attendances = ShiftAttendance::with('shift.schedule')->where('user_id', $userId)
            ->whereBetween('clock_in_at', [$at->copy()->subDays(3), $at])
            ->latest('clock_in_at')->get();
        $sites = Site::whereNotNull('latitude')->whereNotNull('longitude')->get(['id', 'latitude', 'longitude']);

        $work = self::work($at, $crewId, $shifts, $attendances);

        return DB::transaction(fn () => array_map(fn (array $p) => UserLocation::create([
            'user_id' => $userId,
            'latitude' => $p['latitude'],
            'longitude' => $p['longitude'],
            'accuracy' => $p['accuracy'] ?? null,
            'speed' => $p['speed'] ?? null,
            'heading' => $p['heading'] ?? null,
            'battery' => $p['battery'] ?? null,
            'recorded_at' => $at,
            'site_id' => self::siteId($sites, (float) $p['latitude'], (float) $p['longitude']),
        ] + $work), $points));
    }

    /** @return array{crew_id: ?int, shift_id: ?int, status: string} */
    protected static function work(Carbon $at, ?int $crewId, Collection $shifts, Collection $attendances): array
    {
        // Clocked in at that moment: the shift they clocked in for (and its crew, even if they changed crew since)
        $on = $attendances->first(fn ($a) => $a->shift && $a->clock_in_at->lte($at)
            && ($a->clock_out_at ? $a->clock_out_at->gte($at) : $a->shift->endAt()->addHours(self::OVERTIME_HOURS)->gte($at)));
        if ($on) {
            return ['crew_id' => $on->shift->schedule?->crew_id ?? $crewId, 'shift_id' => $on->crew_shift_id, 'status' => 'on_shift'];
        }

        // The shift is running but they did not clock in (yet). After clocking out they are off shift.
        $done = $attendances->filter(fn ($a) => $a->clock_out_at && $a->clock_out_at->lt($at))->pluck('crew_shift_id');
        $running = $shifts->reject(fn ($s) => $done->contains($s->id))
            ->filter(fn ($s) => ShiftClock::opensAt($s)->lte($at) && $s->endAt()->gt($at))
            ->sortByDesc(fn ($s) => $s->startAt()->getTimestamp())->first();

        return ['crew_id' => $crewId, 'shift_id' => $running?->id, 'status' => $running ? 'not_clocked_in' : 'off_shift'];
    }

    /** The closest site within the site radius. */
    protected static function siteId(Collection $sites, float $lat, float $lng): ?int
    {
        return $sites->map(fn ($s) => ['id' => $s->id, 'm' => ShiftClock::distanceMeters($lat, $lng, (float) $s->latitude, (float) $s->longitude)])
            ->filter(fn ($s) => $s['m'] <= ShiftClock::SITE_RADIUS_METERS)->sortBy('m')->first()['id'] ?? null;
    }
}
