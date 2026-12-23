<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\CrewShift;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The shifts of the signed-in user's crew. A shift belongs to the day it starts on; when its end time is not
 * after its start time it ends the next day (a night shift: starts on the 24th, ends on the 25th).
 */
class ShiftController extends Controller
{
    /** What the user should be working on right now, plus the next shift. */
    public function current(Request $request): JsonResponse
    {
        $crew = $this->crew($request);
        $now = $this->now();

        if (! $crew) {
            return ApiResponse::success('You are not in any crew.', ['crew' => null, 'now' => $now->toIso8601String(), 'timezone' => $now->getTimezone()->getName(), 'active' => [], 'next' => null]);
        }

        // A night shift that started yesterday is still running early today, so look one day back.
        $shifts = $this->shifts($crew, $now->copy()->subDay()->startOfDay(), $now->copy()->addDays(14)->endOfDay())
            ->map(fn (CrewShift $s) => $this->present($s, $now));

        $active = $shifts->where('status', 'active')->values();
        $next = $shifts->where('status', 'upcoming')->first();

        return ApiResponse::success($active->isEmpty() ? 'No shift is running right now.' : 'Active shift fetched.', [
            'crew' => $this->crewData($crew), 'now' => $now->toIso8601String(), 'timezone' => $now->getTimezone()->getName(),
            'active' => $active, 'next' => $next,
        ]);
    }

    /** Shifts of the crew for the current week (Monday to Sunday in the system timezone), oldest first. */
    public function index(Request $request): JsonResponse
    {
        $now = $this->now();
        $from = $now->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $to = $from->copy()->addDays(6)->endOfDay();
        $range = ['week_start' => $from->toDateString(), 'week_end' => $to->toDateString(), 'timezone' => $now->getTimezone()->getName()];

        $crew = $this->crew($request);
        if (! $crew) {
            return ApiResponse::list('You are not in any crew.', 'shifts', [], null, ['crew' => null] + $range);
        }

        $shifts = $this->shifts($crew, $from, $to)->map(fn (CrewShift $s) => $this->present($s, $now));

        return ApiResponse::list('Shifts fetched.', 'shifts', $shifts, null, ['crew' => $this->crewData($crew)] + $range);
    }

    /** The current moment in the system timezone (Settings → Timezone), which the shift times are written in. */
    protected function now(): Carbon
    {
        return now()->setTimezone(config('app.timezone'));
    }

    protected function crew(Request $request): ?Crew
    {
        return Crew::whereHas('users', fn ($q) => $q->whereKey($request->user()->id))->first();
    }

    protected function crewData(Crew $crew): array
    {
        return ['id' => $crew->id, 'title' => $crew->title, 'description' => $crew->description];
    }

    /** Shifts of the crew that START between the two moments, with their runsheets. */
    protected function shifts(Crew $crew, CarbonInterface $from, CarbonInterface $to)
    {
        return CrewShift::query()
            ->whereHas('schedule', fn ($q) => $q->where('crew_id', $crew->id))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['runsheet.entries.site'])
            ->orderBy('date')->orderBy('start_time')->orderBy('id')
            ->get();
    }

    protected function present(CrewShift $s, CarbonInterface $now): array
    {
        $tz = $now->getTimezone();
        $date = $s->date->toDateString();
        $start = Carbon::parse($date.' '.substr((string) $s->start_time, 0, 5), $tz);
        $end = Carbon::parse($date.' '.substr((string) $s->end_time, 0, 5), $tz);
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay(); // ends the next day
        }

        $status = $now->lt($start) ? 'upcoming' : ($now->lt($end) ? 'active' : 'ended');
        $rs = $s->runsheet;
        $dayNo = $start->isoWeekday();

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
            'is_overnight' => $end->toDateString() !== $date,
            'duration_minutes' => $start->diffInMinutes($end),
            'status' => $status,
            'minutes_left' => $status === 'active' ? $now->diffInMinutes($end) : null,
            'starts_in_minutes' => $status === 'upcoming' ? $now->diffInMinutes($start) : null,
            'runsheet' => $rs ? [
                'id' => $rs->id,
                'name' => $rs->name,
                'notes' => $rs->notes,
                'tours' => $rs->entries->where('day_of_week', $dayNo)->sortBy('sequence')->values()->map(fn ($e) => [
                    'tour_name' => $e->tour_name,
                    'start_time' => $e->start_time ? substr((string) $e->start_time, 0, 5) : null,
                    'end_time' => $e->end_time ? substr((string) $e->end_time, 0, 5) : null,
                    'site' => $e->site ? ['id' => $e->site->id, 'name' => $e->site->name, 'address' => $e->site->address] : null,
                ])->all(),
            ] : null,
        ];
    }
}
