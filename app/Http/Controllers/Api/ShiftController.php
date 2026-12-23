<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\CrewShift;
use App\Support\ApiResponse;
use App\Support\ShiftPresenter;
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
            return ApiResponse::success('You are not in any crew.', ['crew' => null, 'now' => $now->toIso8601String(), 'timezone' => $now->getTimezone()->getName(), 'active' => [], 'needs_clock_out' => [], 'next' => null]);
        }

        // A night shift that started yesterday is still running early today, so look one day back.
        $uid = $request->user()->id;
        $shifts = $this->shifts($crew, $now->copy()->subDay()->startOfDay(), $now->copy()->addDays(14)->endOfDay(), $uid)
            ->map(fn (CrewShift $s) => ShiftPresenter::present($s, $now, $uid));

        $active = $shifts->where('status', 'active')->values();

        // Shifts that already ended but the user clocked in and never clocked out: the app should offer "Clock out".
        $open = CrewShift::whereHas('attendances', fn ($q) => $q->where('user_id', $uid)->where('status', 'active'))
            ->with(['runsheet.entries.site', 'attendances' => fn ($q) => $q->where('user_id', $uid)])->get()
            ->map(fn (CrewShift $s) => ShiftPresenter::present($s, $now, $uid))
            ->reject(fn ($s) => $active->contains('id', $s['id']))->values();
        $next = $shifts->where('status', 'upcoming')->first();

        return ApiResponse::success($active->isEmpty() ? 'No shift is running right now.' : 'Active shift fetched.', [
            'crew' => $this->crewData($crew), 'now' => $now->toIso8601String(), 'timezone' => $now->getTimezone()->getName(),
            'active' => $active, 'needs_clock_out' => $open, 'next' => $next,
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

        $uid = $request->user()->id;
        $shifts = $this->shifts($crew, $from, $to, $uid)->map(fn (CrewShift $s) => ShiftPresenter::present($s, $now, $uid));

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
    protected function shifts(Crew $crew, CarbonInterface $from, CarbonInterface $to, ?int $uid = null)
    {
        return CrewShift::query()
            ->whereHas('schedule', fn ($q) => $q->where('crew_id', $crew->id))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['runsheet.entries.site', 'attendances' => fn ($q) => $q->where('user_id', $uid)])
            ->orderBy('date')->orderBy('start_time')->orderBy('id')
            ->get();
    }
}
