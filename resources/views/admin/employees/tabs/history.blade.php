@php
    $show = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? \Illuminate\Support\Carbon::parse($v)->format('M j, Y') : $v;
    $dayName = fn ($d) => $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : $d->format('l'));
    // The icon says what happened; a plain edit shows the icon of its section.
    $iconFor = fn ($log) => match (true) {
        str_contains($log->action, 'issued:') => 'box',
        str_contains($log->action, 'returned:') => 'refresh',
        str_contains($log->action, 'deleted'), str_contains($log->action, 'removed'), str_contains($log->action, 'rejected') => 'trash',
        str_contains($log->action, 'verified'), str_contains($log->action, 'signed') => 'check',
        str_contains($log->action, 'link sent') => 'mail',
        default => \App\Support\EmployeeProfileSections::TABS[$log->tab]['icon'] ?? 'edit',
    };
    $toneFor = fn (string $icon) => ['check' => 'is-good', 'refresh' => 'is-info', 'box' => 'is-gold', 'trash' => 'is-bad'][$icon] ?? '';
@endphp
<section class="card pp-card">
    <h3>History <span class="badge badge-muted no-dot">{{ $logs->total() }}</span></h3>
    <nav class="hs-filter" aria-label="Filter by section">
        <a href="{{ $tabUrl('history') }}" class="{{ $filter ? '' : 'active' }}">All</a>
        @foreach (collect($tabs)->except(['overview', 'history']) as $key => $t)
            <a href="{{ $tabUrl('history', ['section' => $key]) }}" class="{{ $filter === $key ? 'active' : '' }}"><x-icon :name="$t['icon']" /> {{ $t['label'] }}</a>
        @endforeach
    </nav>

    @if ($logs->isEmpty())
        <div class="empty"><x-icon name="history" /><h4>Nothing recorded yet</h4><p>Changes made from now on appear here.</p></div>
    @endif

    @foreach ($logs->groupBy(fn ($l) => $l->created_at->toDateString()) as $entries)
        @php $day = $entries->first()->created_at; @endphp
        <h4 class="hs-day">{{ $dayName($day) }} <span>{{ $day->format('M j, Y') }}</span></h4>
        <ol class="hs-list">
            @foreach ($entries as $log)
                @php $icon = $iconFor($log); $changes = $log->changes ?? []; @endphp
                <li>
                    <span class="hs-icon {{ $toneFor($icon) }}"><x-icon :name="$icon" /></span>
                    <div class="hs-body">
                        <div class="hs-top">
                            <strong>{{ $log->action }}</strong>
                            @if (! $filter)<span class="badge badge-muted no-dot">{{ \App\Support\EmployeeProfileSections::TABS[$log->tab]['label'] ?? $log->tab }}</span>@endif
                            @if ($log->source === 'app')<span class="badge badge-info no-dot">Mobile app</span>@endif
                            <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('g:i A') }}</time>
                        </div>
                        <small>by {{ $log->actor?->name ?? 'deleted user' }}@if ($changes) · {{ count($changes) }} {{ \Illuminate\Support\Str::plural('field', count($changes)) }} changed @endif</small>
                        @if ($changes)
                            {{-- Long edits show the first six; the rest opens on click. --}}
                            @foreach (count($changes) > 6 ? [array_slice($changes, 0, 6), array_slice($changes, 6)] : [$changes] as $n => $part)
                                @if ($n)<details class="hs-rest"><summary>Show {{ count($part) }} more <x-icon name="chevron-down" /></summary>@endif
                                <dl class="hs-changes">
                                    @foreach ($part as $c)
                                        <div>
                                            <dt>{{ $c['field'] }}</dt>
                                            <dd>@if (filled($c['old'] ?? null))<s>{{ $show($c['old']) }}</s><x-icon name="arrow-right" />@endif<b>{{ filled($c['new'] ?? null) ? $show($c['new']) : 'Cleared' }}</b></dd>
                                        </div>
                                    @endforeach
                                </dl>
                                @if ($n)</details>@endif
                            @endforeach
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endforeach
    @if ($logs->hasPages()){{ $logs->links() }}@endif
</section>
