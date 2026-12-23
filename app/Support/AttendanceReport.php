<?php

namespace App\Support;

use App\Models\Crew;
use App\Models\CrewShift;
use App\Models\ShiftAttendance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Hours worked per user for a period. A shift belongs to the day it starts on, so a night shift
 * (20:00 to 06:00) counts fully on its start date. Hours are clock-out minus clock-in plus the admin's
 * adjustment, and are split into day shifts and night shifts.
 */
class AttendanceReport
{
    public const RANGES = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'current_week' => 'This week', 'last_week' => 'Last week',
        'current_month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom dates',
    ];

    /** @return array{0: Carbon, 1: Carbon, 2: string} first day, last day, range key */
    public static function period(?string $range, ?string $from, ?string $to): array
    {
        $now = now();
        $range = array_key_exists((string) $range, self::RANGES) ? $range : 'today';

        switch ($range) {
            case 'today': $a = $now->copy(); $b = $now->copy(); break;
            case 'yesterday': $a = $now->copy()->subDay(); $b = $a->copy(); break;
            case 'last_week': $a = $now->copy()->subWeek()->startOfWeek(); $b = $a->copy()->endOfWeek(); break;
            case 'current_month': $a = $now->copy()->startOfMonth(); $b = $now->copy()->endOfMonth(); break;
            case 'last_month': $a = $now->copy()->subMonthNoOverflow()->startOfMonth(); $b = $a->copy()->endOfMonth(); break;
            case 'custom':
                try {
                    $a = Carbon::parse($from ?: $now->toDateString()); $b = Carbon::parse($to ?: $a->toDateString());
                } catch (\Throwable) {
                    $a = $now->copy(); $b = $now->copy();
                }
                if ($b->lt($a)) {
                    [$a, $b] = [$b, $a];
                }
                break;
            default: $a = $now->copy()->startOfWeek(); $b = $a->copy()->endOfWeek();
        }

        return [$a->startOfDay(), $b->endOfDay(), $range];
    }

    /** Attendance rows of the period (newest shift first), filtered. */
    public static function records(Carbon $from, Carbon $to, ?int $userId = null, ?int $crewId = null, ?string $status = null)
    {
        return ShiftAttendance::query()
            ->with(['user:id,name,email', 'shift.schedule.crew:id,title', 'shift.runsheet:id,name'])
            ->whereHas('shift', function ($q) use ($from, $to, $crewId) {
                $q->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
                $crewId && $q->whereHas('schedule', fn ($s) => $s->where('crew_id', $crewId));
            })
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when(in_array($status, ['active', 'completed'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('clock_in_at');
    }

    /**
     * Per user totals, plus overall totals.
     *
     * @return array{rows: Collection, totals: array<string, int>}
     */
    public static function summary(Carbon $from, Carbon $to, ?int $userId = null, ?int $crewId = null): array
    {
        $now = now();
        $stats = [];
        $blank = fn ($user, $crew = null) => [
            'user' => $user, 'crew' => $crew, 'assigned' => 0, 'scheduled' => 0, 'attended' => 0, 'open' => 0, 'missed' => 0,
            'day' => 0, 'night' => 0, 'adjust' => 0, 'total' => 0,
        ];

        // What was worked
        foreach (self::records($from, $to, $userId, $crewId)->get() as $a) {
            $r = &$stats[$a->user_id];
            $r ??= $blank($a->user, $a->shift->schedule->crew->title ?? null);
            if (! $a->clock_out_at) {
                $r['open']++;
                unset($r);
                continue;
            }
            $r['attended']++;
            $mins = $a->payableMinutes();
            $r[$a->shift->isNight() ? 'night' : 'day'] += $mins;
            $r['adjust'] += $a->manual_adjustment;
            $r['total'] += $mins;
            unset($r);
        }

        // What was expected: every shift of the period for every current member of its crew
        $shifts = CrewShift::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('schedule', fn ($q) => $crewId ? $q->where('crew_id', $crewId) : $q)
            ->with(['schedule.crew.users:id,name,email', 'attendances:id,crew_shift_id,user_id'])->get();

        foreach ($shifts as $shift) {
            $done = $shift->attendances->pluck('user_id')->all();
            foreach ($shift->schedule->crew->users as $u) {
                if ($userId && $u->id !== $userId) {
                    continue;
                }
                $r = &$stats[$u->id];
                $r ??= $blank($u, $shift->schedule->crew->title);
                $r['assigned']++;
                $r['scheduled'] += $shift->scheduledMinutes();
                if (! in_array($u->id, $done, true) && $now->greaterThanOrEqualTo($shift->endAt())) {
                    $r['missed']++;
                }
                unset($r);
            }
        }

        $rows = collect($stats)->sortBy(fn ($r) => mb_strtolower($r['user']->name ?? ''))->values();
        $totals = ['assigned' => 0, 'scheduled' => 0, 'attended' => 0, 'open' => 0, 'missed' => 0, 'day' => 0, 'night' => 0, 'adjust' => 0, 'total' => 0];
        foreach ($rows as $r) {
            foreach ($totals as $k => $_) {
                $totals[$k] += $r[$k];
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
