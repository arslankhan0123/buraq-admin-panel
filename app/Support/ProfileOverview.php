<?php

namespace App\Support;

use App\Models\CrewShift;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Support\Collection;

/** The numbers and the week shown on the Overview tab. */
class ProfileOverview
{
    /** @return array<string, mixed> */
    public static function build(User $person, EmployeeProfile $profile): array
    {
        $now = now();
        $monday = $now->copy()->startOfWeek();
        $crew = $person->crew()->first();
        $shifts = $crew ? self::shifts($crew->id, $monday->toDateString(), $monday->copy()->addDays(6)->toDateString()) : collect();
        $next = $crew ? self::shifts($crew->id, $now->copy()->subDay()->toDateString(), $now->copy()->addDays(60)->toDateString())->first(fn ($s) => $s->endAt()->gt($now)) : null;

        // Share of the finished shifts of the last 30 days that were clocked in to.
        $r = AttendanceReport::summary($now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), $person->id)['rows']->first();
        $counted = $r ? $r['attended'] + $r['missed'] : 0;

        $certs = $person->certificates()->orderBy('name')->get();
        $week = [];
        foreach (array_keys(EmployeeProfileSections::DAYS) as $i => $key) {
            $date = $monday->copy()->addDays($i);
            $today = $shifts->filter(fn ($s) => $s->date->isSameDay($date))->values();
            $week[] = [
                'date' => $date,
                'status' => $today->isNotEmpty() ? 'scheduled' : $profile->{"availability_{$key}"},
                'times' => $today->map(fn ($s) => self::time($s->startAt()).' – '.self::time($s->endAt()))->all(),
            ];
        }

        return [
            'crew' => $crew,
            'scheduled_minutes' => $shifts->sum(fn ($s) => $s->scheduledMinutes()),
            'attendance' => $counted ? (int) round($r['attended'] / $counted * 100) : null,
            'certificates' => $certs,
            'verified' => $certs->filter(fn ($c) => $c->status === 'verified' && ! $c->isExpired())->count(),
            'items_out' => $person->items()->out()->count(),
            'next_shift' => $next,
            'week' => $week,
            'alerts' => self::alerts($certs),
        ];
    }

    protected static function shifts(int $crewId, string $from, string $to): Collection
    {
        return CrewShift::whereHas('schedule', fn ($q) => $q->where('crew_id', $crewId))
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->whereNotNull('start_time')->whereNotNull('end_time')
            ->orderBy('date')->orderBy('start_time')->get();
    }

    /** @return list<array{text: string, tone: string, certificate: EmployeeCertificate}> */
    protected static function alerts(Collection $certs): array
    {
        $out = [];
        foreach ($certs as $c) {
            if ($c->isExpired()) {
                $out[] = ['text' => "{$c->name} expired on ".$c->expires_on->format('M j, Y'), 'tone' => 'danger', 'certificate' => $c];
            } elseif ($c->status === 'pending') {
                $out[] = ['text' => "{$c->name} awaiting verification", 'tone' => 'warning', 'certificate' => $c];
            } elseif ($c->status === 'verified' && $c->expiresSoon()) {
                $out[] = ['text' => "{$c->name} expires on ".$c->expires_on->format('M j, Y'), 'tone' => 'warning', 'certificate' => $c];
            }
        }

        return $out;
    }

    /** 7am, 7:30am */
    public static function time(\DateTimeInterface $t): string
    {
        return $t->format('i') === '00' ? $t->format('ga') : $t->format('g:ia');
    }
}
