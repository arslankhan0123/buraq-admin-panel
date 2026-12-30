@extends('layouts.app')
@section('title', 'Crews')
@section('content')
<div class="page-head">
    <div><h1>Crews</h1><p>Groups of users. A user can be in one crew only.</p></div>
    <div class="flex items-center gap-3 wrap">
        @can('crews.create')<a href="{{ route('admin.crews.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add crew</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search crew title"></div>
        <button class="btn">Filter</button>
    </form>
    @if ($crews->isEmpty())
        <div class="empty"><x-icon name="users" /><h4>No crews yet</h4><p>Create a crew and choose which users belong to it.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Crew</th><th>Members</th><th>Created</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($crews as $crew)
                <tr>
                    <td><strong>{{ $crew->title }}</strong>@if ($crew->description)<div class="dim sm">{{ \Illuminate\Support\Str::limit($crew->description, 70) }}</div>@endif</td>
                    <td>
                        <span class="badge badge-violet no-dot">{{ $crew->users_count }} {{ \Illuminate\Support\Str::plural('user', $crew->users_count) }}</span>
                        @if ($crew->users->isNotEmpty())<div class="dim sm">{{ $crew->users->pluck('name')->implode(', ') }}@if ($crew->users_count > $crew->users->count()) +{{ $crew->users_count - $crew->users->count() }} more @endif</div>@endif
                    </td>
                    <td class="muted">{{ $crew->created_at->format('d M Y') }}</td>
                    <td><div class="actions">
                        @can('locations.view')
                        @php($on = $online[$crew->id] ?? 0)
                        <a href="{{ route('admin.locations.index', ['crew' => $crew->id]) }}" class="btn btn-sm btn-icon btn-live {{ $on ? 'has-online' : '' }}" data-crew-online="{{ $crew->id }}" title="Live location: {{ $on }} online" aria-label="Live location of {{ $crew->title }}, {{ $on }} online"><x-icon name="site" /><span class="live-count">{{ $on }}</span></a>
                        @endcan
                        @can('shifts.view')<button type="button" class="btn btn-sm btn-icon" title="Shifts" data-shifts data-crew="{{ $crew->id }}" data-name="{{ $crew->title }}" data-load="{{ route('admin.crews.shifts', $crew) }}" data-save="{{ route('admin.crews.shifts.update', $crew) }}"><x-icon name="calendar" /></button>@endcan
                        @can('crews.view')<a href="{{ route('admin.crews.show', $crew) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>@endcan
                        @can('crews.edit')<a href="{{ route('admin.crews.edit', $crew) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endcan
                        @can('crews.delete')
                        <form method="POST" action="{{ route('admin.crews.destroy', $crew) }}" data-confirm="Delete the crew {{ $crew->title }}? Its users stay, they just leave the crew.">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $crews->links() }}
    @endif
</div>

@can('locations.view')
<script>
(function () {
    // Keeps the number of people online on each location button up to date
    var buttons = document.querySelectorAll('[data-crew-online]');
    if (!buttons.length) return;
    setInterval(function () {
        if (document.hidden) return;
        fetch(@json(route('admin.locations.crews')), {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                buttons.forEach(function (b) {
                    var n = d.counts[b.dataset.crewOnline] || 0;
                    b.querySelector('.live-count').textContent = n;
                    b.classList.toggle('has-online', n > 0);
                    b.title = 'Live location: ' + n + ' online';
                    b.setAttribute('aria-label', b.getAttribute('aria-label').replace(/\d+ online$/, n + ' online'));
                });
            }).catch(function () {});
    }, 15000);
})();
</script>
@endcan

@can('shifts.view')
<div class="cs-modal" id="cs_modal" hidden>
    <div class="cs-dialog">
        <div class="cs-head">
            <div class="cs-title"><x-icon name="calendar" /> <h3>Assign shifts</h3></div>
            <button type="button" class="btn btn-sm btn-icon btn-ghost" id="cs_close" aria-label="Close"><x-icon name="x" /></button>
        </div>
        <form method="POST" id="cs_form" class="cs-form">
            @csrf @method('PUT')
            <input type="hidden" name="week_start_date" id="cs_week">
            <div class="cs-sub">
                <p class="muted" style="margin:0 0 10px">Manage shifts for <strong id="cs_crew"></strong></p>
                <div class="cs-nav">
                    <button type="button" class="btn btn-sm btn-icon" id="cs_prev" title="Previous week"><x-icon name="arrow-left" /></button>
                    <span class="badge badge-violet no-dot" id="cs_range"></span>
                    <button type="button" class="btn btn-sm btn-icon" id="cs_next" title="Next week"><x-icon name="arrow-right" /></button>
                    <span class="badge badge-success no-dot" id="cs_total" style="margin-left:auto">Total weekly time: 0h</span>
                </div>
            </div>
            <div class="cs-body">
                <div id="cs_days"></div>
                <div class="cs-notes">
                    <label for="cs_notes">Weekly notes</label>
                    <textarea name="notes" id="cs_notes" class="textarea" rows="2" placeholder="Add any general instructions for the crew this week..."></textarea>
                </div>
            </div>
            <div class="cs-foot">
                <button type="button" class="btn btn-ghost" id="cs_cancel">Cancel</button>
                <button class="btn btn-primary" id="cs_save"><x-icon name="check" /> Save schedule</button>
            </div>
        </form>
    </div>
</div>
<style>
.cs-modal{position:fixed;inset:0;z-index:60;background:rgba(2,6,12,.7);display:flex;align-items:flex-start;justify-content:center;padding:3vh 2vw;overflow:auto}
.cs-modal[hidden]{display:none}
.cs-dialog{width:100%;max-width:none;background:var(--surface-solid);border:1px solid var(--border);border-radius:18px;box-shadow:0 30px 80px rgba(0,0,0,.55);display:flex;flex-direction:column;max-height:92vh}
.cs-head{display:flex;align-items:center;justify-content:space-between;padding:16px 22px 8px}
.cs-title{display:flex;align-items:center;gap:10px;color:var(--accent)}.cs-title h3{margin:0;color:var(--text);white-space:nowrap}
.cs-form{display:flex;flex-direction:column;min-height:0;flex:1}
.cs-sub{padding:8px 22px 14px;border-bottom:1px solid var(--border)}
.cs-nav{display:flex;align-items:center;gap:10px}
.cs-body{padding:18px 22px;overflow-y:auto;flex:1}
.cs-day{border:1px solid var(--border);border-radius:14px;margin-bottom:16px;background:rgba(255,255,255,.02)}
.cs-day-head{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid var(--border);font-weight:600}
.cs-day-head .date{color:var(--text-muted);font-weight:500;font-size:13px}
.cs-list{padding:16px 16px 4px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;align-items:start}
@media(max-width:1100px){.cs-list{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:700px){.cs-list{grid-template-columns:1fr}}
.cs-empty{grid-column:1/-1;color:var(--text-muted);text-align:center;padding:10px;font-size:13px}
.cs-shift{position:relative;border:1px solid var(--border);border-radius:12px;padding:12px;margin:0;background:rgba(255,255,255,.02)}
.cs-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.cs-grid .full{grid-column:1/-1}
.cs-grid label{display:block;font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:4px}
.cs-grid .tot{float:right;color:var(--accent);font-weight:700}
.cs-x{position:absolute;top:-12px;right:-8px;background:var(--surface-solid)}
.cs-add{display:block;width:calc(100% - 32px);margin:0 16px 14px;border:1px dashed var(--accent);border-radius:12px;padding:10px;background:transparent;color:var(--accent);font-weight:600;cursor:pointer}
.cs-shift .input,.cs-shift .select{height:34px;min-height:0;padding:4px 10px;font-size:12.5px;border-radius:8px}
.cs-shift{padding:10px 10px 8px}
.cs-grid{gap:6px 8px}
.cs-grid label{font-size:10.5px;margin-bottom:2px}
.cs-day{margin-bottom:10px;border-radius:12px}
.cs-day-head{padding:8px 14px;font-size:14px}
.cs-list{padding:10px 12px 2px;gap:10px}
.cs-add{padding:6px;margin:0 12px 10px;width:calc(100% - 24px);font-size:12.5px}
.cs-x{width:26px;height:26px;padding:0;top:-8px;right:-6px}
.cs-body{padding:12px 18px}
.cs-locked input,.cs-locked select{pointer-events:none;opacity:.75}
.cs-add:hover{background:rgba(45,212,191,.07)}
.cs-notes{border-radius:14px;padding:14px;border:1px solid var(--border)}.cs-notes label{display:block;font-size:12px;font-weight:700;color:var(--text-muted);margin-bottom:6px}
.cs-foot{display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid var(--border)}
</style>
<script>
(function () {
    var runsheets = @json($runsheets);
    var limits = @json($weekLimits);
    var can = {create: @json(auth()->user()->can('shifts.create')), edit: @json(auth()->user()->can('shifts.edit')), del: @json(auth()->user()->can('shifts.delete'))};
    var modal = document.getElementById('cs_modal'), form = document.getElementById('cs_form'), days = document.getElementById('cs_days');
    var weekEl = document.getElementById('cs_week'), range = document.getElementById('cs_range'), total = document.getElementById('cs_total');
    var loadUrl = '', index = 0, monday = null;
    var names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    var MONTH = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]; }); }
    function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function parse(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
    function addDays(d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; }
    function fmt(d) { return String(d.getDate()).padStart(2, '0') + ' ' + MONTH[d.getMonth()]; }
    function mondayOf(d) { var x = new Date(d.getFullYear(), d.getMonth(), d.getDate()); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; }
    function dur(mins) { var h = Math.floor(mins / 60), m = mins % 60; return m ? h + 'h ' + m + 'm' : h + 'h'; }

    function updateWeek() {
        var sum = 0;
        days.querySelectorAll('.cs-shift').forEach(function (s) { sum += Number(s.dataset.min || 0); });
        total.textContent = 'Total weekly time: ' + dur(sum);
    }
    function updateShift(item) {
        var st = item.querySelector('[name$="[start_time]"]').value, en = item.querySelector('[name$="[end_time]"]').value, t = item.querySelector('.tot');
        if (!st || !en) { t.textContent = ''; item.dataset.min = 0; updateWeek(); return; }
        var a = st.split(':'), b = en.split(':'), m = (+b[0] * 60 + +b[1]) - (+a[0] * 60 + +a[1]);
        if (m < 0) m += 1440;
        item.dataset.min = m; t.textContent = 'Total time: ' + dur(m); updateWeek();
    }
    function autoName(item) {
        var d = item.querySelector('[name$="[date]"]').value, rs = item.querySelector('.rs-sel'), place = rs.value ? rs.options[rs.selectedIndex].text.trim() : '';
        var day = d ? names[(parse(d).getDay() + 6) % 7] : '';
        var inner = [day, place].filter(Boolean).join(' ');
        item.querySelector('.nm').value = inner ? 'Regular Shift (' + inner + ')' : 'Regular Shift';
    }

    function addShift(date, data) {
        var list = document.getElementById('list-' + date), ph = list.querySelector('.cs-empty');
        if (ph) ph.remove();
        var i = index++, el = document.createElement('div');
        el.className = 'cs-shift';
        var opts = '<option value="">Select runsheet</option>' + runsheets.map(function (r) { return '<option value="' + r.id + '"' + (data && String(data.runsheet_id) === String(r.id) ? ' selected' : '') + '>' + esc(r.name) + '</option>'; }).join('');
        el.innerHTML =
            (can.del ? '<button type="button" class="btn btn-sm btn-icon cs-x" title="Remove shift"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" width="14" height="14"><path d="M18 6 6 18M6 6l12 12"/></svg></button>' : '') +
            '<input type="hidden" name="shifts[' + i + '][id]" value="' + esc(data ? data.id : '') + '">' +
            '<input type="hidden" name="shifts[' + i + '][date]" value="' + date + '">' +
            '<div class="cs-grid">' +
            '<div><label>Shift type</label><select class="select" name="shifts[' + i + '][type]"><option value="site" disabled>Assigned site (coming soon)</option><option value="runsheet" selected>Runsheet</option></select></div>' +
            '<div><label>Select runsheet</label><select class="select rs-sel" name="shifts[' + i + '][runsheet_id]" required>' + opts + '</select></div>' +
            '<div class="full"><label>Shift name</label><input class="input nm" name="shifts[' + i + '][shift_name]" value="' + esc(data ? data.shift_name : '') + '" placeholder="Auto from day + runsheet (editable)"></div>' +
            '<div><label>Start time</label><input type="time" class="input" name="shifts[' + i + '][start_time]" value="' + esc(data && data.start_time ? data.start_time : '08:00') + '" required></div>' +
            '<div><label>End time <span class="tot"></span></label><input type="time" class="input" name="shifts[' + i + '][end_time]" value="' + esc(data && data.end_time ? data.end_time : '16:00') + '" required></div>' +
            '</div>';
        if (data && !can.edit) el.classList.add('cs-locked');
        list.appendChild(el);
        var rs = el.querySelector('.rs-sel');
        rs.addEventListener('change', function () {
            var r = runsheets.filter(function (x) { return String(x.id) === rs.value; })[0];
            if (r) {
                var dayNo = ((parse(date).getDay() + 6) % 7) + 1, t = (r.day_times || {})[dayNo] || {};
                if (t.start) el.querySelector('[name$="[start_time]"]').value = t.start.substring(0, 5);
                if (t.end) el.querySelector('[name$="[end_time]"]').value = t.end.substring(0, 5);
            }
            autoName(el); updateShift(el);
        });
        el.querySelectorAll('input[type=time]').forEach(function (t) { t.addEventListener('input', function () { updateShift(el); }); });
        var xb = el.querySelector('.cs-x');
        if (xb) xb.addEventListener('click', function () {
            el.remove();
            if (!list.querySelector('.cs-shift')) list.innerHTML = '<div class="cs-empty">No shifts assigned for this day</div>';
            updateWeek();
        });
        if (!data || !data.shift_name) autoName(el);
        updateShift(el);
    }

    function draw() {
        weekEl.value = iso(monday);
        range.textContent = fmt(monday) + ' – ' + fmt(addDays(monday, 6)) + ', ' + addDays(monday, 6).getFullYear();
        var today = iso(new Date());
        days.innerHTML = '';
        names.forEach(function (n, k) {
            var d = addDays(monday, k), ds = iso(d), sec = document.createElement('div');
            sec.className = 'cs-day';
            sec.innerHTML = '<div class="cs-day-head"><span>' + n + (ds === today ? ' <span class="badge badge-success no-dot">TODAY</span>' : '') + '</span><span class="date">' + fmt(d) + ', ' + d.getFullYear() + '</span></div>' +
                '<div class="cs-list" id="list-' + ds + '"><div class="cs-empty">No shifts assigned for this day</div></div>' +
                (can.create ? '<button type="button" class="cs-add" data-date="' + ds + '">+ Add shift</button>' : '<div style="height:12px"></div>');
            days.appendChild(sec);
        });
        days.querySelectorAll('.cs-add').forEach(function (b) { b.addEventListener('click', function () { addShift(b.dataset.date); }); });
        updateWeek();
    }

    function offset() { return Math.round((monday - mondayOf(new Date())) / 604800000); }
    function updateNav() {
        var o = offset();
        var p = document.getElementById('cs_prev'), n = document.getElementById('cs_next');
        p.disabled = limits.prev !== null && -o >= limits.prev;
        n.disabled = limits.next !== null && o >= limits.next;
        p.style.opacity = p.disabled ? .35 : 1; n.style.opacity = n.disabled ? .35 : 1;
        p.style.cursor = p.disabled ? 'not-allowed' : ''; n.style.cursor = n.disabled ? 'not-allowed' : '';
    }
    function applyRights() {
        document.getElementById('cs_notes').readOnly = !can.edit;
        document.getElementById('cs_save').hidden = !(can.create || can.edit || can.del);
    }
    function load() {
        applyRights();
        index = 0; draw(); updateNav();
        fetch(loadUrl + '?week=' + iso(monday), {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            document.getElementById('cs_notes').value = d.notes || '';
            (d.shifts || []).forEach(function (s) { addShift(s.date, s); });
        });
    }

    document.querySelectorAll('[data-shifts]').forEach(function (b) {
        b.addEventListener('click', function () {
            loadUrl = b.dataset.load; form.action = b.dataset.save;
            document.getElementById('cs_crew').textContent = b.dataset.name;
            monday = mondayOf(new Date()); modal.hidden = false; document.body.style.overflow = 'hidden'; load();
        });
    });
    // "Assign shift" on an employee profile links here with ?shifts=<crew id>: open that crew's window right away.
    var wanted = new URLSearchParams(location.search).get('shifts');
    var opener = wanted && document.querySelector('[data-shifts][data-crew="' + parseInt(wanted, 10) + '"]');
    if (opener) opener.click();
    function close() { modal.hidden = true; document.body.style.overflow = ''; }
    document.getElementById('cs_close').addEventListener('click', close);
    document.getElementById('cs_cancel').addEventListener('click', close);
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });
    document.getElementById('cs_prev').addEventListener('click', function () { if (this.disabled) return; monday = addDays(monday, -7); load(); });
    document.getElementById('cs_next').addEventListener('click', function () { if (this.disabled) return; monday = addDays(monday, 7); load(); });
})();
</script>
@endcan
@endsection
