@extends('layouts.app')
@section('title', 'Location history')
@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .lh-layout { display: grid; grid-template-columns: 350px minmax(0, 1fr); gap: 18px; align-items: start; margin-top: 16px; }
    .lh-filter .select, .lh-filter .input { max-width: 170px; }
    .lh-filter label { display: grid; gap: 4px; font-size: 12px; font-weight: 600; color: var(--text-muted); }
    .lh-filter { align-items: end; padding: 12px 18px; }
    #lh-list { overflow-y: auto; }
    #lh-map { height: 55vh; min-height: 240px; background: var(--bg-2); }
    [data-theme="dark"] #lh-map .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(.92) contrast(.9) saturate(.8); }
    #lh-map .leaflet-popup-content { font: 500 13px/1.5 var(--font); margin: 12px 14px; }
    .lh-user { padding: 14px 16px 10px; border-bottom: 1px solid var(--border); position: sticky; top: 0; background: var(--surface-solid); z-index: 1; }
    .lh-user strong { display: flex; align-items: center; gap: 8px; }
    .lh-user i { width: 12px; height: 12px; border-radius: 4px; flex: none; }
    .lh-user small, .lh-stop small { color: var(--text-muted); font-size: 12.5px; }
    .lh-day { padding: 10px 16px 4px; font-size: 12px; font-weight: 700; color: var(--text-muted); }
    .lh-stop { display: grid; grid-template-columns: 14px 1fr; gap: 12px; width: 100%; padding: 9px 16px; border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .lh-stop:hover, .lh-stop:focus-visible { background: var(--surface-2); }
    .lh-stop .dot { width: 12px; height: 12px; margin-top: 4px; border-radius: 50%; border: 3px solid var(--c); }
    .lh-stop.site .dot { background: var(--c); }
    .lh-stop.move .dot { width: 6px; height: 6px; margin: 7px 3px 0; border: 0; background: var(--text-dim); }
    .lh-stop b { font-weight: 600; }
    .lh-stop.move b { font-weight: 500; color: var(--text-muted); }
    .lh-stop b, .lh-stop small { display: block; }
    .lh-stop span { display: block; min-width: 0; }
    .lh-msg { padding: 28px 18px; text-align: center; color: var(--text-muted); margin: 0; }
    .loc-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--border); }
    @media (max-width: 960px) { .lh-layout { grid-template-columns: 1fr; } #lh-list { max-height: 45vh; } }
</style>

<div class="page-head">
    <div><h1>Location history</h1><p>{{ $ownOnly ? 'Where you have been on any day.' : 'Where a user or a crew has been on any day.' }}</p></div>
    <a href="{{ route('admin.locations.index', $crew ? ['crew' => $crew->id] : []) }}" class="btn"><x-icon name="navigation" /> Live locations</a>
</div>

<div class="card">
    <form class="toolbar lh-filter" id="lh-form">
        @unless ($ownOnly)
        <label>User<select class="select" name="user"><option value="">{{ $crews->isEmpty() ? 'Choose a user' : 'All users' }}</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select></label>
        @if ($crews->isNotEmpty())
        <label>Crew<select class="select" name="crew"><option value="">Any crew</option>@foreach ($crews as $c)<option value="{{ $c->id }}" @selected(request('crew') == $c->id)>{{ $c->title }}</option>@endforeach</select></label>
        @endif
        @endunless
        <label>From<input type="date" class="input" name="from" value="{{ request('from', $today) }}" max="{{ $today }}" required></label>
        <label>To<input type="date" class="input" name="to" value="{{ request('to', $today) }}" max="{{ $today }}" required></label>
        <label>Shift<select class="select" name="shift"><option value="">All shifts</option></select></label>
        <label>Status<select class="select" name="status"><option value="">Any status</option>@foreach (\App\Models\UserLocation::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></label>
        <button class="btn btn-primary">Show</button>
    </form>
</div>

<div class="lh-layout">
    <div class="card" style="overflow:hidden"><div id="lh-list" aria-live="polite"><p class="lh-msg">Choose a user or a crew, then the dates.</p></div></div>
    <div class="card" style="overflow:hidden"><div id="lh-map"></div></div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    var DATA_URL = @json(route('admin.locations.history.data')), STATUS = @json(\App\Models\UserLocation::STATUSES), OWN = @json($ownOnly);
    var COLORS = ['#0f766e', '#c2410c', '#1d4ed8', '#a16207', '#7e22ce', '#15803d', '#b91c1c', '#0e7490'];
    var form = document.getElementById('lh-form'), list = document.getElementById('lh-list'), mapEl = document.getElementById('lh-map');
    var wantedShift = @json(request('shift')), run = 0;

    var map = L.map(mapEl).setView([30.3753, 69.3451], 5), layer = L.layerGroup().addTo(map), siteLayer = L.layerGroup().addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);

    // On wide screens the map and the list end where the window ends, so the page itself does not scroll
    function fit() {
        var wide = window.innerWidth > 960, end = parseFloat(getComputedStyle(document.querySelector('.content')).paddingBottom) + 2;
        [mapEl, list].forEach(function (el) {
            el.style[el === mapEl ? 'height' : 'maxHeight'] = wide ? Math.max(240, Math.floor(window.innerHeight - (el.getBoundingClientRect().top + window.scrollY) - end)) + 'px' : '';
        });
        map.invalidateSize();
    }
    window.addEventListener('resize', fit); window.addEventListener('load', fit); fit();

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function dur(m) { return m < 1 ? 'under 1 min' : m < 60 ? m + ' min' : Math.floor(m / 60) + 'h ' + (m % 60) + 'm'; }
    function message(t) { list.innerHTML = '<p class="lh-msg">' + esc(t) + '</p>'; }
    function mark(at, color, label, text) {
        return L.circleMarker(at, { radius: 8, weight: 3, color: '#ffffff', fillColor: color, fillOpacity: 1 }).addTo(layer).bindPopup(text).bindTooltip(label, { direction: 'top', offset: [0, -8] });
    }

    function draw(d) {
        layer.clearLayers(); siteLayer.clearLayers(); list.innerHTML = '';
        var bounds = [];
        d.sites.forEach(function (s) {
            L.circle([s.lat, s.lng], { radius: d.radius, weight: 1.5, color: '#475569', dashArray: '4 4', fillOpacity: .08 }).addTo(siteLayer).bindTooltip(s.name);
        });
        var sel = form.elements.shift;
        sel.innerHTML = '<option value="">All shifts</option>' + d.shifts.map(function (s) { return '<option value="' + s.id + '"' + (String(s.id) === String(wantedShift) ? ' selected' : '') + '>' + esc(s.name) + '</option>'; }).join('');
        if (!d.users.length) { message('No locations saved for this selection.'); return; }

        d.users.forEach(function (u, n) {
            var color = COLORS[n % COLORS.length], head = document.createElement('div'), day = '';
            head.className = 'lh-user';
            head.innerHTML = '<strong><i style="background:' + color + '"></i>' + esc(u.name) + '</strong><small>' + (u.distance_m >= 1000 ? (u.distance_m / 1000).toFixed(1) + ' km' : u.distance_m + ' m') + ' · ' + u.points + (u.points === 1 ? ' point' : ' points') + '<br>' + esc(u.from) + ' – ' + esc(u.to) + '</small>';
            list.appendChild(head);

            u.path.forEach(function (line) {
                var ll = line.map(function (p) { bounds.push([p[0], p[1]]); return [p[0], p[1]]; });
                L.polyline(ll, { color: '#ffffff', weight: 8, opacity: .75, interactive: false }).addTo(layer);
                L.polyline(ll, { color: color, weight: 4, opacity: .85 }).addTo(layer).bindTooltip(u.name, { sticky: true });
                line.forEach(function (p) { L.circleMarker([p[0], p[1]], { radius: 3, weight: 0, fillColor: color, fillOpacity: .9 }).addTo(layer).bindTooltip(u.name + ', ' + p[2]); });
            });

            u.stops.forEach(function (s) {
                if (s.day !== day) { day = s.day; list.insertAdjacentHTML('beforeend', '<div class="lh-day">' + esc(day) + '</div>'); }
                var when = s.from === s.to ? s.from : s.from + ' – ' + s.to + ' (' + dur(s.minutes) + ')';
                var row = document.createElement('button');
                row.type = 'button'; row.className = 'lh-stop ' + s.type; row.style.setProperty('--c', color);
                row.innerHTML = '<span class="dot"></span><span><b>' + esc(s.place) + '</b><small>' + esc(when) + (s.status ? ' · ' + esc(STATUS[s.status] || s.status) : '') + '</small></span>';
                var m = s.type === 'move' ? null : mark([s.lat, s.lng], color, s.place, '<strong>' + esc(u.name) + '</strong><br>' + esc(s.place) + '<br>' + esc(s.day) + '<br>' + esc(when));
                row.addEventListener('click', function () { map.setView([s.lat, s.lng], Math.max(map.getZoom(), 16)); if (m) { m.openPopup(); } });
                list.appendChild(row);
            });

            var a = u.path[0][0], z = u.path[u.path.length - 1], b = z[z.length - 1];
            if (u.points > 1) {
                L.marker([a[0], a[1]], { icon: tag('Start', color) }).addTo(layer).bindPopup(esc(u.name) + '<br>Start: ' + esc(u.from));
                L.marker([b[0], b[1]], { icon: tag('End', color) }).addTo(layer).bindPopup(esc(u.name) + '<br>End: ' + esc(u.to));
            }
        });
        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 16 });
    }
    function tag(text, color) {
        return L.divIcon({ className: '', iconSize: [0, 0], html: '<span style="position:absolute;transform:translate(-50%,' + (text === 'Start' ? '-190%' : '80%') + ');padding:2px 8px;border-radius:8px;background:' + color + ';color:#fff;font:700 11px/1.5 sans-serif;white-space:nowrap">' + text + '</span>' });
    }

    function load() {
        var q = new URLSearchParams(new FormData(form));
        Array.from(q.keys()).forEach(function (k) { if (!q.get(k)) { q.delete(k); } });
        if (wantedShift) { q.set('shift', wantedShift); }
        if (!OWN && !q.get('user') && !q.get('crew')) { message('Choose a user or a crew, then the dates.'); return; }
        history.replaceState(null, '', '?' + q);
        message('Loading…');
        var mine = ++run;
        fetch(DATA_URL + '?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) {
            if (r.status === 401 || r.status === 419) { window.location.reload(); return null; }
            return r.json().then(function (d) { return { ok: r.ok, d: d }; });
        }).then(function (r) {
            if (!r || mine !== run) { return; }
            if (r.ok) { draw(r.d); return; }
            layer.clearLayers();
            message(r.d.errors ? Object.values(r.d.errors)[0][0] : 'This history could not be loaded.');
        }).catch(function () { if (mine === run) { message('Connection problem. Press Show to try again.'); } });
    }

    form.addEventListener('submit', function (e) { e.preventDefault(); wantedShift = form.elements.shift.value; load(); });
    // Another person, crew or period has other shifts
    ['user', 'crew', 'from', 'to'].forEach(function (n) { var el = form.elements[n]; if (el) { el.addEventListener('change', function () { form.elements.shift.value = ''; }); } });
    load();
})();
</script>
@endsection
