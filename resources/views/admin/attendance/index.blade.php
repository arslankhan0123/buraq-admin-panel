@extends('layouts.app')
@section('title', 'Attendance')
@section('content')
@php
    $label = fn (int $m) => \App\Models\ShiftAttendance::minutesLabel($m);
    $t = $summary['totals'];
    $canEdit = auth()->user()->can('attendance.edit');
    $canDelete = auth()->user()->can('attendance.delete');
@endphp
<div class="page-head">
    <div><h1>Attendance</h1><p>{{ $ownOnly ? 'Your own clock-ins and clock-outs.' : 'Clock-in and clock-out of crew shifts.' }} A night shift counts on the day it starts.</p></div>
</div>

<div class="card">
    <form class="toolbar" method="GET" id="att-filter">
        <select class="select" name="range" id="att-range" onchange="document.getElementById('att-custom').hidden = this.value !== 'custom'; if (this.value !== 'custom') this.form.submit()" style="max-width:160px">
            @foreach (\App\Support\AttendanceReport::RANGES as $k => $l)<option value="{{ $k }}" @selected($range === $k)>{{ $l }}</option>@endforeach
        </select>
        <span id="att-custom" class="flex items-center gap-2" @if ($range !== 'custom') hidden @endif>
            <input type="date" class="input" name="from" value="{{ request('from', $from->toDateString()) }}" style="max-width:160px">
            <span class="dim">to</span>
            <input type="date" class="input" name="to" value="{{ request('to', $to->toDateString()) }}" style="max-width:160px">
        </span>
        @unless ($ownOnly)
        <select class="select" name="user_id" style="max-width:200px"><option value="">All users</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }}</option>@endforeach</select>
        <select class="select" name="crew_id" style="max-width:180px"><option value="">All crews</option>@foreach ($crews as $c)<option value="{{ $c->id }}" @selected(request('crew_id') == $c->id)>{{ $c->title }}</option>@endforeach</select>
        @endunless
        <select class="select" name="status" style="max-width:190px"><option value="">All records</option><option value="active" @selected(request('status') === 'active')>Clocked in (not out)</option><option value="completed" @selected(request('status') === 'completed')>Completed</option></select>
        <button class="btn">Filter</button>
        <span class="dim sm" style="margin-left:auto">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</span>
    </form>
</div>

<div class="grid grid-4" style="margin-top:16px">
    <div class="card stat"><div class="stat-top"><span class="stat-label">Total hours worked</span><span class="stat-icon"><x-icon name="clock" /></span></div><div class="stat-value" style="font-size:26px;font-weight:700;margin-top:8px">{{ $label($t['total']) }}</div><div class="dim sm">of {{ $label($t['scheduled']) }} scheduled</div></div>
    <div class="card stat"><div class="stat-top"><span class="stat-label">Day shifts</span><span class="stat-icon"><x-icon name="sun" /></span></div><div class="stat-value" style="font-size:26px;font-weight:700;margin-top:8px">{{ $label($t['day']) }}</div><div class="dim sm">starts and ends the same day</div></div>
    <div class="card stat"><div class="stat-top"><span class="stat-label">Night shifts</span><span class="stat-icon"><x-icon name="moon" /></span></div><div class="stat-value" style="font-size:26px;font-weight:700;margin-top:8px">{{ $label($t['night']) }}</div><div class="dim sm">end the next day</div></div>
    <div class="card stat"><div class="stat-top"><span class="stat-label">Missed shifts</span><span class="stat-icon"><x-icon name="alert" /></span></div><div class="stat-value" style="font-size:26px;font-weight:700;margin-top:8px">{{ $t['missed'] }}</div><div class="dim sm">{{ $t['attended'] }} completed · {{ $t['open'] }} still clocked in</div></div>
</div>

<details class="card acc" style="margin-top:16px">
    <summary class="card-head acc-head">
        <div><h3>Hours per user</h3><p>Worked time (clock-out minus clock-in, plus any adjustment) split into day and night shifts.</p></div>
        <div class="acc-meta"><span class="dim sm">{{ $summary['rows']->count() }} {{ \Illuminate\Support\Str::plural('user', $summary['rows']->count()) }} · {{ $label($t['total']) }} worked</span><span class="acc-chev"><x-icon name="chevron-down" /></span></div>
    </summary>
    @if ($summary['rows']->isEmpty())
        <div class="empty"><x-icon name="clock" /><h4>No shifts in this period</h4><p>Assign shifts to a crew from the Crews page, then clock-ins appear here.</p></div>
    @else
    <div class="table-wrap"><table class="table att-table">
        <thead><tr><th>User</th><th>Crew</th><th>Shifts</th><th>Scheduled</th><th>Day hours</th><th>Night hours</th><th>Adjust</th><th>Total worked</th><th>Missed</th></tr></thead>
        <tbody>
        @foreach ($summary['rows'] as $r)
            <tr>
                <td><strong>{{ $r['user']->name }}</strong><div class="dim sm">{{ $r['user']->email }}</div></td>
                <td class="muted">{{ $r['crew'] ?? '—' }}</td>
                <td>{{ $r['attended'] }} / {{ $r['assigned'] }}@if ($r['open'])<div class="dim sm">{{ $r['open'] }} open</div>@endif</td>
                <td class="muted">{{ $label($r['scheduled']) }}</td>
                <td>{{ $label($r['day']) }}</td>
                <td>{{ $label($r['night']) }}</td>
                <td class="muted">{{ $r['adjust'] > 0 ? '+' : '' }}{{ $r['adjust'] }}m</td>
                <td><strong>{{ $label($r['total']) }}</strong></td>
                <td>@if ($r['missed'])<span class="badge badge-danger no-dot">{{ $r['missed'] }}</span>@else<span class="dim">0</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="3"><strong>Total</strong></td><td class="muted">{{ $label($t['scheduled']) }}</td><td>{{ $label($t['day']) }}</td><td>{{ $label($t['night']) }}</td><td class="muted">{{ $t['adjust'] > 0 ? '+' : '' }}{{ $t['adjust'] }}m</td><td><strong>{{ $label($t['total']) }}</strong></td><td>{{ $t['missed'] }}</td></tr></tfoot>
    </table></div>
    @endif
</details>

<div class="card" style="margin-top:16px">
    <div class="card-head"><div><h3>Clock-ins</h3><p>Every clock-in and clock-out of the period.</p></div></div>
    @if ($records->isEmpty())
        <div class="empty"><x-icon name="clock" /><h4>No clock-ins</h4><p>Nobody clocked in during this period.</p></div>
    @else
    <div class="table-wrap"><table class="table att-table">
        <thead><tr><th>User</th><th>Shift</th><th>Clock in</th><th>Clock out</th><th>Worked</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        @foreach ($records as $a)
            @php $s = $a->shift; $late = $a->clock_in_at->gt($s->startAt()) ? (int) $s->startAt()->diffInMinutes($a->clock_in_at) : 0; @endphp
            <tr>
                <td><strong>{{ $a->user->name }}</strong><div class="dim sm">{{ $s->schedule->crew->title ?? '' }}</div></td>
                <td>
                    <span class="att-shift" title="{{ $s->shift_name }}">{{ $s->shift_name }}</span> <span class="badge {{ $s->isNight() ? 'badge-violet' : 'badge-info' }} no-dot">{{ $s->isNight() ? 'Night' : 'Day' }}</span>
                    <div class="dim sm">{{ $s->startAt()->format('d M, h:i A') }} → {{ $s->endAt()->format('d M, h:i A') }}</div>
                </td>
                <td>
                    {{ $a->clock_in_at->format('d M, h:i A') }}
                    @if ($a->clock_in_image)<a href="{{ route('admin.attendance.image', [$a, 'in']) }}" target="_blank" class="att-photo" data-photo="{{ $a->user->name }} · Clock in · {{ $a->clock_in_at->format('d M Y, h:i A') }}">(Photo)</a>@endif
                    <div class="dim sm">
                        @if ($late > 5)<span style="color:var(--warning)">{{ $late }}m late</span>@endif
                        @if ($late > 5 && $a->clock_in_latitude) · @endif
                        @if ($a->clock_in_latitude)<a href="https://www.google.com/maps?q={{ $a->clock_in_latitude }},{{ $a->clock_in_longitude }}" target="_blank" rel="noopener">map</a>@endif
                    </div>
                </td>
                <td>
                    @if ($a->clock_out_at)
                        {{ $a->clock_out_at->format('d M, h:i A') }}
                        @if ($a->clock_out_image)<a href="{{ route('admin.attendance.image', [$a, 'out']) }}" target="_blank" class="att-photo" data-photo="{{ $a->user->name }} · Clock out · {{ $a->clock_out_at->format('d M Y, h:i A') }}">(Photo)</a>@endif
                        @if ($a->clock_out_latitude)<div class="dim sm"><a href="https://www.google.com/maps?q={{ $a->clock_out_latitude }},{{ $a->clock_out_longitude }}" target="_blank" rel="noopener">map</a></div>@endif
                    @else<span class="dim">—</span>@endif
                </td>
                <td>
                    @if ($a->clock_out_at)<strong>{{ $label($a->payableMinutes()) }}</strong>@if ($a->manual_adjustment)<div class="dim sm">{{ $label($a->workedMinutes()) }} {{ $a->manual_adjustment > 0 ? '+' : '' }}{{ $a->manual_adjustment }}m</div>@endif @else<span class="dim">—</span>@endif
                    @if ($a->admin_note)<div class="dim sm" title="{{ $a->admin_note }}">note: {{ \Illuminate\Support\Str::limit($a->admin_note, 30) }}</div>@endif
                </td>
                <td>@if ($a->clock_out_at)<span class="badge badge-success no-dot">Completed</span>@else<span class="badge badge-warning no-dot">Clocked in</span>@endif</td>
                <td><div class="actions">
                    @if ($canEdit)<a href="{{ route('admin.attendance.edit', $a) }}" class="btn btn-sm btn-icon" title="Adjust hours"><x-icon name="edit" /></a>@endif
                    @if ($canDelete)
                    <form method="POST" action="{{ route('admin.attendance.destroy', $a) }}" data-confirm="Delete this attendance record of {{ $a->user->name }}?">
                        @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                    </form>
                    @endif
                </div></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    {{ $records->links() }}
    @endif
</div>

<dialog id="photo-box" class="photo-box" aria-labelledby="photo-title">
    <div class="photo-head"><strong id="photo-title"></strong><button type="button" class="btn btn-sm btn-icon" data-close aria-label="Close"><x-icon name="x" /></button></div>
    <img alt="">
    <p class="muted" hidden>This photo could not be loaded.</p>
</dialog>
<script>
(function () {
    var box = document.getElementById('photo-box'), img = box.querySelector('img'), err = box.querySelector('p'), title = document.getElementById('photo-title');
    document.addEventListener('click', function (e) {
        var a = e.target.closest('[data-photo]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return; // still opens in a new tab with Ctrl+click
        e.preventDefault();
        title.textContent = a.dataset.photo; img.alt = a.dataset.photo;
        err.hidden = true; img.hidden = false; img.src = a.href;
        box.showModal();
    });
    img.addEventListener('error', function () { if (img.getAttribute('src')) { img.hidden = true; err.hidden = false; } });
    box.addEventListener('click', function (e) { if (e.target === box || e.target.closest('[data-close]')) box.close(); });
    box.addEventListener('close', function () { img.removeAttribute('src'); });
})();
</script>
@endsection
