@php
    $next = $o['next_shift'];
    $hours = intdiv($o['scheduled_minutes'], 60).' h'.($o['scheduled_minutes'] % 60 ? ' '.($o['scheduled_minutes'] % 60).' m' : '');
    $first = $o['week'][0]['date'];
    $last = $o['week'][6]['date'];
@endphp
@foreach ($o['alerts'] as $a)
    <div class="pp-alert is-{{ $a['tone'] }}">
        <x-icon name="alert" /><strong>{{ $a['text'] }}</strong>
        @if ($a['certificate']->file_path)
            <a href="{{ route('admin.users.profile.certificates.show', [$person, $a['certificate']]) }}" target="_blank" rel="noopener">Review document</a>
        @else
            <a href="{{ $tabUrl('trades') }}#certificates">Open certificates</a>
        @endif
    </div>
@endforeach

<div class="pp-stats">
    <div class="card"><x-icon name="calendar" /><div><small>Scheduled this week</small><strong>{{ $hours }}</strong></div></div>
    <div class="card"><x-icon name="chart" /><div><small>Attendance · 30 days</small><strong>{{ $o['attendance'] === null ? '—' : $o['attendance'].'%' }}</strong></div></div>
    <div class="card"><x-icon name="shield" /><div><small>Certificates verified</small><strong>{{ $o['verified'] }} of {{ $o['certificates']->count() }}</strong></div></div>
    <div class="card"><x-icon name="box" /><div><small>Items issued</small><strong>{{ $o['items_out'] }}</strong></div></div>
</div>

<div class="pp-two">
    <section class="card pp-card">
        <h3>Current assignment</h3>
        <dl class="pp-dl">
            <dt>Project</dt><dd>{{ $profile->project?->name ?? '—' }}</dd>
            <dt>Supervisor</dt><dd>{{ $profile->supervisor?->name ?? '—' }}</dd>
            <dt>Crew</dt><dd>{{ $o['crew']?->title ?? '—' }}</dd>
            <dt>Next shift</dt><dd>@if ($next){{ $next->startAt()->format('D, M j') }} · {{ \App\Support\ProfileOverview::time($next->startAt()) }} – {{ \App\Support\ProfileOverview::time($next->endAt()) }}@else—@endif</dd>
            <dt>Site orientation</dt><dd>@if ($profile->site_orientation)<span class="badge no-dot {{ $profile->site_orientation === 'Completed' ? 'badge-success' : 'badge-warning' }}">{{ $profile->site_orientation }}</span>@else—@endif</dd>
        </dl>
    </section>
    <section class="card pp-card">
        <h3>Skills &amp; approvals</h3>
        <dl class="pp-dl">
            <dt>Skills</dt><dd class="pp-tags">@forelse ($profile->skills ?? [] as $s)<span class="badge badge-violet no-dot">{{ $s }}</span>@empty—@endforelse</dd>
            <dt>Equipment</dt><dd>{{ $profile->equipment_authorization ?: '—' }}</dd>
            @foreach ($o['certificates'] as $c)
                <dt>{{ $c->name }}</dt><dd><span class="badge {{ $c->badge() }}">{{ $c->statusLabel() }}</span></dd>
            @endforeach
        </dl>
    </section>
</div>

<section class="card pp-week">
    <h3><x-icon name="calendar" /> {{ $first->format('M j') }} – {{ $last->format($first->month === $last->month ? 'j' : 'M j') }}</h3>
    <div class="pp-days">
        @foreach ($o['week'] as $d)
            <div class="{{ $d['date']->isToday() ? 'is-today' : '' }}">
                <strong>{{ $d['date']->format('D, M j') }}</strong>
                @if ($d['status'] === 'scheduled')<span class="badge badge-info no-dot">Scheduled</span>
                @elseif ($d['status'] === 'available')<span class="badge badge-success no-dot">Available</span>
                @elseif ($d['status'] === 'off')<span class="badge badge-muted no-dot">Off</span>
                @else<span class="dim sm">Not set</span>@endif
                @foreach ($d['times'] as $t)<small>{{ $t }}</small>@endforeach
            </div>
        @endforeach
    </div>
</section>
