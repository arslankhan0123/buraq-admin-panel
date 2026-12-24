@extends('layouts.app')
@section('title', 'Live locations')
@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .loc-layout { display: grid; grid-template-columns: 330px minmax(0, 1fr); gap: 18px; align-items: start; }
    .loc-list { max-height: calc(100vh - 290px); overflow-y: auto; }
    .loc-item { display: flex; gap: 12px; align-items: center; padding: 13px 16px; border-bottom: 1px solid var(--border); cursor: pointer; transition: background .15s; }
    .loc-item:last-child { border-bottom: 0; }
    .loc-item:hover, .loc-item.active { background: var(--surface-2); }
    .loc-item .dot { width: 10px; height: 10px; border-radius: 50%; flex: none; background: var(--text-dim); }
    .loc-item .dot.on { background: var(--success); box-shadow: 0 0 0 4px rgba(52, 211, 153, .18); }
    .loc-item .dot.off { background: var(--warning); }
    .loc-item strong { display: block; font-weight: 600; }
    .loc-item small { color: var(--text-muted); font-size: 12.5px; }
    .loc-item .loc-place { display: block; color: var(--accent); font-weight: 600; }
    .loc-map-card { overflow: hidden; }
    #live-map { height: calc(100vh - 290px); min-height: 240px; background: var(--bg-2); }
    [data-theme="dark"] #live-map .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(.92) contrast(.9) saturate(.8); }
    #live-map .leaflet-popup-content { font: 500 13px/1.5 var(--font); margin: 12px 14px; }
    .loc-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--border); }
    @media (max-width: 960px) { .loc-layout { grid-template-columns: 1fr; } .loc-list { max-height: 260px; } #live-map { height: 55vh; } }
</style>

<div class="page-head">
    <div><h1>{{ $crew ? $crew->title : 'Live locations' }}</h1><p>{{ $crew ? 'Real-time position of this crew’s users,' : 'Real-time position of your users,' }} sent from their mobile app. Updates every {{ $refreshSeconds }} seconds.</p></div>
    <div class="flex items-center gap-3 wrap">
        @if ($crew)
            <a href="{{ route('admin.crews.index') }}" class="btn"><x-icon name="arrow-left" /> Back to crews</a>
            <a href="{{ route('admin.locations.index') }}" class="btn">Show all users</a>
        @endif
        <a href="{{ route('admin.locations.history', $crew ? ['crew' => $crew->id] : []) }}" class="btn"><x-icon name="clock" /> Location history</a>
        <span class="badge badge-success" id="online-badge">0 online</span>
        <button class="btn" id="refresh-now" type="button"><x-icon name="refresh" /> Refresh</button>
    </div>
</div>

<div class="loc-layout">
    <div class="card">
        <div class="loc-toolbar"><strong>Users</strong><small class="dim" id="updated-at">Loading…</small></div>
        <div class="loc-list" id="user-list"></div>
    </div>
    <div class="card loc-map-card">
        <div class="loc-toolbar">
            <small class="dim" id="map-hint">Click a user to focus the map.</small>
            <span class="flex items-center gap-2">
                <a class="btn btn-sm" id="history-btn" href="#" hidden>History</a>
                <button class="btn btn-sm" id="trail-btn" type="button" disabled>Show today's path</button>
            </span>
        </div>
        <div id="live-map"></div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    var DATA_URL = @json(route('admin.locations.data', $crew ? ['crew' => $crew->id] : []));
    var TRAIL_URL = @json(route('admin.locations.trail', ['user' => '__ID__']));
    var REFRESH_MS = {{ $refreshSeconds }} * 1000;

    var map = L.map('live-map', { zoomControl: true }).setView([30.3753, 69.3451], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);

    // On wide screens the map and the list end where the window ends, so the page itself does not scroll
    var mapEl = document.getElementById('live-map');
    function fit() {
        var wide = window.innerWidth > 960, list = document.getElementById('user-list');
        var end = parseFloat(getComputedStyle(document.querySelector('.content')).paddingBottom) + 2;
        [mapEl, list].forEach(function (el) {
            var room = Math.max(240, Math.floor(window.innerHeight - (el.getBoundingClientRect().top + window.scrollY) - end)) + 'px';
            el.style[el === mapEl ? 'height' : 'maxHeight'] = wide ? room : '';
        });
        map.invalidateSize();
    }
    window.addEventListener('resize', fit);
    window.addEventListener('load', fit);
    fit();

    var markers = {}, selected = null, trailLine = null, firstFit = true;
    var listEl = document.getElementById('user-list');

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function popup(u) {
        var l = u.location;
        var rows = ['<strong>' + esc(u.name) + '</strong> <span style="color:#5a6a65">· ' + esc(u.role) + '</span>',
                    (l.online ? 'Online' : 'Last seen') + ' ' + esc(l.recorded_human)];
        if (l.place) rows.push(esc(l.place));
        if (l.battery != null) rows.push('Battery: ' + esc(l.battery) + '%');
        if (l.speed_kmh != null) rows.push('Speed: ' + esc(l.speed_kmh) + ' km/h');
        if (l.accuracy != null) rows.push('Accuracy: ±' + Math.round(l.accuracy) + ' m');
        if (u.phone) rows.push(esc(u.phone));
        return rows.join('<br>');
    }

    function render(payload) {
        document.getElementById('online-badge').textContent = payload.online + ' online';
        document.getElementById('updated-at').textContent = 'Updated ' + new Date().toLocaleTimeString();

        var bounds = [], seen = {};
        listEl.innerHTML = '';

        if (!payload.users.length) { listEl.innerHTML = '<p class="dim sm" style="padding:16px;margin:0">No active users here.</p>'; }
        payload.users.forEach(function (u) {
            var l = u.location;
            var item = document.createElement('div');
            item.className = 'loc-item' + (selected === u.id ? ' active' : '');
            var state = l ? (l.online ? 'on' : 'off') : '';
            item.innerHTML = '<span class="dot ' + state + '"></span><div style="min-width:0"><strong>' + esc(u.name) + '</strong><small>' +
                (l ? (l.online ? 'Online · ' : 'Last seen ') + esc(l.recorded_human) + (l.battery != null ? ' · ' + esc(l.battery) + '%' : '') : 'No location yet') +
                '</small>' + (l && l.place ? '<small class="loc-place">' + esc(l.place) + '</small>' : '') + '</div>';
            item.addEventListener('click', function () { select(u.id, true); });
            listEl.appendChild(item);

            if (!l) { return; }
            seen[u.id] = true;
            var ll = [l.latitude, l.longitude];
            bounds.push(ll);
            var style = { radius: 9, weight: 3, color: '#ffffff', fillColor: l.online ? '#0f9488' : '#94a3b8', fillOpacity: 1 };

            if (markers[u.id]) {
                markers[u.id].setLatLng(ll).setStyle(style).setPopupContent(popup(u));
            } else {
                markers[u.id] = L.circleMarker(ll, style).addTo(map).bindPopup(popup(u))
                    .bindTooltip(u.name, { direction: 'top', offset: [0, -8] });
                markers[u.id].on('click', function () { select(u.id, false); });
            }
        });

        Object.keys(markers).forEach(function (id) {
            if (!seen[id]) { map.removeLayer(markers[id]); delete markers[id]; }
        });

        if (firstFit && bounds.length) {
            map.fitBounds(bounds, { padding: [50, 50], maxZoom: 15 });
            firstFit = false;
        }
        document.getElementById('trail-btn').disabled = !(selected && markers[selected]);
    }

    function select(id, pan) {
        selected = id;
        var h = document.getElementById('history-btn');
        h.hidden = false; h.href = @json(route('admin.locations.history')) + '?user=' + id;
        document.getElementById('trail-btn').disabled = !markers[id];
        if (markers[id] && pan) {
            map.setView(markers[id].getLatLng(), Math.max(map.getZoom(), 15));
            markers[id].openPopup();
        }
        load();
    }

    function load() {
        fetch(DATA_URL, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401 || r.status === 419) { window.location.reload(); return null; }
                return r.ok ? r.json() : null;
            })
            .then(function (p) { if (p) { render(p); } })
            .catch(function () { document.getElementById('updated-at').textContent = 'Connection problem — retrying…'; });
    }

    document.getElementById('refresh-now').addEventListener('click', load);

    document.getElementById('trail-btn').addEventListener('click', function () {
        if (!selected) { return; }
        fetch(TRAIL_URL.replace('__ID__', selected), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (t) {
                if (trailLine) { map.removeLayer(trailLine); trailLine = null; }
                if (!t.points.length) { document.getElementById('map-hint').textContent = 'No recorded path for ' + t.user + ' today.'; return; }
                trailLine = L.polyline(t.points.map(function (p) { return [p[0], p[1]]; }), { color: '#0f9488', weight: 4, opacity: .85 }).addTo(map);
                map.fitBounds(trailLine.getBounds(), { padding: [50, 50], maxZoom: 16 });
                document.getElementById('map-hint').textContent = t.user + ' · ' + t.points.length + ' points on ' + t.date;
            });
    });

    load();
    setInterval(function () { if (!document.hidden) { load(); } }, REFRESH_MS);
})();
</script>
@endsection
