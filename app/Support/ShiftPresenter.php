<?php

namespace App\Support;

use App\Models\CrewShift;
use Carbon\CarbonInterface;

/** One shift as the mobile API returns it, with the user's attendance state. */
class ShiftPresenter
{
    public static function present(CrewShift $s, CarbonInterface $now, ?int $userId = null): array
    {
        $start = $s->startAt()->setTimezone($now->getTimezone());
        $end = $s->endAt()->setTimezone($now->getTimezone());
        $date = $s->date->toDateString();

        $status = $now->lt($start) ? 'upcoming' : ($now->lt($end) ? 'active' : 'ended');
        $rs = $s->runsheet;
        $dayNo = $start->isoWeekday();
        $attendance = $userId ? $s->attendances->firstWhere('user_id', $userId) : null;

        return [
            'id' => $s->id,
            'name' => $s->shift_name,
            'type' => $s->type,
            'date' => $date,
            'end_date' => $end->toDateString(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'start_at' => $start->toIso8601String(),
            'end_at' => $end->toIso8601String(),
            'is_overnight' => $s->isNight(),
            'duration_minutes' => (int) $start->diffInMinutes($end),
            'status' => $status,
            'minutes_left' => $status === 'active' ? (int) $now->diffInMinutes($end) : null,
            'starts_in_minutes' => $status === 'upcoming' ? (int) $now->diffInMinutes($start) : null,
            'attendance' => ShiftClock::state($s, $attendance, $now) + ['radius_meters' => ShiftClock::SITE_RADIUS_METERS],
            'runsheet' => $rs ? [
                'id' => $rs->id,
                'name' => $rs->name,
                'notes' => $rs->notes,
                'tours' => $rs->entries->where('day_of_week', $dayNo)->sortBy('sequence')->values()->map(fn ($e) => [
                    'tour_name' => $e->tour_name,
                    'start_time' => $e->start_time ? substr((string) $e->start_time, 0, 5) : null,
                    'end_time' => $e->end_time ? substr((string) $e->end_time, 0, 5) : null,
                    'site' => $e->site ? ['id' => $e->site->id, 'name' => $e->site->name, 'address' => $e->site->address, 'latitude' => $e->site->latitude, 'longitude' => $e->site->longitude] : null,
                ])->all(),
            ] : null,
        ];
    }
}
