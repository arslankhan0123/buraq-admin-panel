@extends('layouts.app')
@section('title', 'Timezone')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>The timezone the whole system runs in: pages, shift schedules and API times.</p></div></div>
@include('admin.settings._tabs')

<div class="grid grid-main">
    <form method="POST" action="{{ route('admin.settings.timezone.update') }}" class="card" id="tz-form">
        @csrf @method('PUT')
        <div class="card-head"><div><h3>System timezone</h3><p>Shift times are clock times in this timezone, so a night shift starts and ends on the right dates.</p></div><x-icon name="clock" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body grid" style="gap:14px">
            <div class="field">
                <label for="tz-search">Select active timezone</label>
                <input type="search" id="tz-search" class="input" placeholder="Search, e.g. Karachi, Edmonton, +05:00" autocomplete="off">
            </div>
            <div class="field">
                <select id="timezone" name="timezone" class="select" size="8" style="height:auto;background-image:none;padding-right:12px" required></select>
                @error('timezone')<span class="error">{{ $message }}</span>@enderror
            </div>
            <p class="muted" style="margin:0">Current active system time:
                <strong id="tz-clock" style="color:var(--accent)">{{ now()->format('d M Y, h:i:s A (T)') }}</strong>
                <span id="tz-preview-wrap" hidden> · in the selected timezone: <strong id="tz-preview" style="color:var(--accent)"></strong></span>
            </p>
            <p class="muted" style="margin:0">
                @if ($saved) Saved timezone: <strong>{{ $saved }}</strong>.
                @else No timezone saved yet, so the default <strong>{{ $default }}</strong> (APP_TIMEZONE in .env) is used. @endif
            </p>
        </div>
        <div class="card-body form-actions" style="border-top:1px solid var(--border)">
            @if ($saved)
                <button class="btn btn-ghost" name="reset" value="1" formnovalidate>Use default ({{ $default }})</button>
            @endif
            <button class="btn btn-primary"><x-icon name="check" /> Save timezone</button>
        </div>
    </form>
</div>

<script>
(function () {
    var all = @json($options), current = @json($current);
    var sel = document.getElementById('timezone'), search = document.getElementById('tz-search');
    var clock = document.getElementById('tz-clock'), prev = document.getElementById('tz-preview'), wrap = document.getElementById('tz-preview-wrap');
    var chosen = @json(old('timezone', $current));

    function fill(q) {
        q = (q || '').toLowerCase().trim();
        sel.innerHTML = '';
        all.forEach(function (t) {
            if (q && t.label.toLowerCase().indexOf(q) === -1) return;
            var o = document.createElement('option');
            o.value = t.id; o.textContent = t.label; if (t.id === chosen) o.selected = true;
            sel.appendChild(o);
        });
        var s = sel.querySelector('option:checked'); if (s) s.scrollIntoView({block: 'center'});
    }
    function fmt(tz) {
        return new Intl.DateTimeFormat('en-GB', {timeZone: tz, day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true, timeZoneName: 'short'}).format(new Date());
    }
    function tick() {
        clock.textContent = fmt(current);
        if (chosen && chosen !== current) { wrap.hidden = false; prev.textContent = fmt(chosen); } else { wrap.hidden = true; }
    }
    sel.addEventListener('change', function () { chosen = sel.value; tick(); });
    search.addEventListener('input', function () { fill(search.value); });
    fill(''); tick(); setInterval(tick, 1000);
})();
</script>
@endsection
