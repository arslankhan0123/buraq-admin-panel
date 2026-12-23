@extends('layouts.app')
@section('title', $runsheet->name)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.runsheets.index') }}">Runsheets</a> / <span>{{ $runsheet->name }}</span></div>
        <h1>{{ $runsheet->name }}</h1>
        <p><span class="badge badge-success no-dot">Recurring weekly schedule</span> @if ($runsheet->notes)<span style="margin-left:8px">{{ $runsheet->notes }}</span>@endif</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('admin.runsheets.index') }}" class="btn btn-ghost">Back</a>
        @can('runsheets.edit')<a href="{{ route('admin.runsheets.edit', $runsheet) }}" class="btn"><x-icon name="edit" /> Edit</a>@endcan
    </div>
</div>

@foreach (\App\Models\Runsheet::DAYS as $n => $dayName)
    @php
        $entries = $runsheet->entries->where('day_of_week', $n)->values();
        $fmt = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('h:i A') : null;
    @endphp
    <div class="card rs-day">
        <div class="card-head">
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                <h3 style="margin:0">{{ $dayName }}</h3>
                @if ($runsheet->dayStart($n) && $runsheet->dayEnd($n))<span class="badge badge-violet no-dot"><x-icon name="clock" style="width:12px;height:12px" /> {{ $fmt($runsheet->dayStart($n)) }} – {{ $fmt($runsheet->dayEnd($n)) }}</span>@endif
            </div>
            <span class="badge badge-muted no-dot">{{ $entries->count() }} {{ \Illuminate\Support\Str::plural('tour', $entries->count()) }}</span>
        </div>
        <div class="card-body">
            @if ($entries->isEmpty())
                <p class="dim" style="margin:0;text-align:center;padding:10px">No tours scheduled.</p>
            @else
                <div class="rs-grid" id="grid-{{ $n }}">
                    @foreach ($entries as $e)
                        @php
                            $has = $e->start_time && $e->end_time;
                            if ($has) { $s = \Carbon\Carbon::parse($e->start_time); $en = \Carbon\Carbon::parse($e->end_time); if ($en->lt($s)) { $en->addDay(); } }
                        @endphp
                        <div class="rs-tour {{ $loop->iteration > 6 ? 'rs-extra' : '' }}">
                            <div class="rs-tour-head"><span class="rs-no">{{ $loop->iteration }}</span><strong>{{ $e->tour_name }}</strong></div>
                            <div class="rs-site"><x-icon name="site" style="width:14px;height:14px" /> {{ $e->site?->name ?? 'N/A' }}</div>
                            <div class="rs-times">
                                <div><span>Start</span><strong>{{ $has ? $s->format('h:i A') : 'N/A' }}</strong></div>
                                <div><span>End</span><strong>{{ $has ? $en->format('h:i A') : 'N/A' }}</strong></div>
                                <div><span>Duration</span><strong>{{ $has ? $s->diff($en)->format('%hh %im') : 'N/A' }}</strong></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($entries->count() > 6)
                    <div style="text-align:center;margin-top:12px"><button type="button" class="btn btn-sm rs-more" data-grid="grid-{{ $n }}" data-more="{{ $entries->count() - 6 }}">See more ({{ $entries->count() - 6 }})</button></div>
                @endif
            @endif
        </div>
    </div>
@endforeach
<style>
.rs-day{margin-bottom:18px;border-left:3px solid var(--accent)}
.rs-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
@media(max-width:1100px){.rs-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.rs-grid{grid-template-columns:1fr}}
.rs-tour{border:1px solid var(--border);border-radius:12px;padding:14px;background:rgba(255,255,255,.02)}
.rs-tour-head{display:flex;align-items:center;gap:10px}
.rs-no{flex:none;width:26px;height:26px;border-radius:7px;background:var(--accent);color:#04201e;font-weight:700;font-size:12px;display:inline-flex;align-items:center;justify-content:center}
.rs-site{display:flex;align-items:center;gap:6px;margin:10px 0;color:var(--text-muted);font-size:13px}
.rs-times{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;padding-top:10px;border-top:1px solid var(--border)}
.rs-times span{display:block;font-size:10px;font-weight:700;text-transform:uppercase;color:var(--text-muted);margin-bottom:2px}
.rs-times strong{font-size:12px;white-space:nowrap}
.rs-extra{display:none}.rs-grid.open .rs-extra{display:block}
</style>
<script>
document.querySelectorAll('.rs-more').forEach(function (b) {
    b.addEventListener('click', function () {
        var open = document.getElementById(b.dataset.grid).classList.toggle('open');
        b.textContent = open ? 'See less' : 'See more (' + b.dataset.more + ')';
    });
});
</script>
@endsection
