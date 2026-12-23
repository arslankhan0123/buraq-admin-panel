@extends('layouts.app')
@php $editing = $runsheet->exists; @endphp
@section('title', $editing ? 'Edit runsheet' : 'Create runsheet')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.runsheets.index') }}">Runsheets</a> / <span>{{ $editing ? $runsheet->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Update weekly runsheet' : 'New weekly runsheet' }}</h1>
        <p>Add as many site tours as you need under each day.</p>
    </div>
</div>

<form method="POST" action="{{ $editing ? route('admin.runsheets.update', $runsheet) : route('admin.runsheets.store') }}" id="rs_form">
    @csrf @if ($editing) @method('PUT') @endif

    @if ($errors->any())
        <div class="card" style="border-color:rgba(248,113,113,.4);margin-bottom:18px"><div class="card-body">
            <strong style="color:#f87171">Please correct the following:</strong>
            <ul style="margin:8px 0 0;padding-left:18px">@foreach (collect($errors->all())->unique() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div></div>
    @endif

    <div class="card" style="margin-bottom:18px">
        <div class="card-body form-grid">
            <x-field name="name" label="Route name" :value="old('name', $runsheet->name)" required span placeholder="Mobile Patrol Route" />
            <x-field name="notes" type="textarea" label="Notes" :value="old('notes', $runsheet->notes)" span :rows="2" placeholder="Optional weekly instructions" />
        </div>
    </div>

    @foreach (\App\Models\Runsheet::DAYS as $n => $dayName)
        <div class="card rs-day-card" data-day="{{ $n }}" style="margin-bottom:16px;border-left:3px solid var(--accent)">
            <div class="card-head">
                <div style="display:flex;align-items:center;gap:12px"><h3 style="margin:0">{{ $dayName }}</h3><small class="dim day-count">No tours</small></div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <label class="rs-lbl">Start <input type="time" name="start_{{ $n }}" class="input" value="{{ old("start_{$n}", $runsheet->dayStart($n) ?: '08:00') }}" required></label>
                    <label class="rs-lbl">End <input type="time" name="end_{{ $n }}" class="input" value="{{ old("end_{$n}", $runsheet->dayEnd($n) ?: '16:00') }}" required></label>
                    <button type="button" class="btn btn-sm add-entry" data-day="{{ $n }}"><x-icon name="plus" /> Add tour</button>
                </div>
            </div>
            <div class="card-body entries" data-day="{{ $n }}"><p class="dim empty-day" style="margin:0;text-align:center;padding:8px">No tours scheduled for {{ $dayName }}.</p></div>
        </div>
    @endforeach

    <div class="form-actions" style="position:sticky;bottom:0;padding:14px 0;background:var(--bg, transparent)">
        <a href="{{ route('admin.runsheets.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save runsheet' : 'Create runsheet' }}</button>
    </div>
</form>
<template id="rs_trash"><x-icon name="trash" /></template>
<div id="rs_notice" style="display:none;position:fixed;top:90px;right:20px;z-index:50;max-width:340px;padding:12px 14px;border-radius:10px;background:var(--surface-solid);border:1px solid var(--accent);box-shadow:0 8px 24px rgba(0,0,0,.4);font-size:13px"></div>
<style>
.rs-lbl{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-muted)}.rs-lbl .input{height:36px;width:148px}
.rs-entry{border:1px solid var(--border);border-radius:12px;padding:12px;margin-bottom:10px;background:rgba(255,255,255,.02)}
.rs-row{display:grid;grid-template-columns:30px minmax(0,1.5fr) minmax(0,1.4fr) 150px 130px 130px 40px;gap:10px;align-items:end}
@media(max-width:1100px){.rs-row{grid-template-columns:30px 1fr 1fr}}
.rs-row label{display:block;font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:4px}
.rs-num{width:28px;height:28px;border-radius:50%;background:var(--accent);color:#04201e;font-weight:700;font-size:12px;display:inline-flex;align-items:center;justify-content:center;align-self:center}
.rs-qty{display:flex;gap:4px;align-items:center}.rs-qty .input{width:62px}.rs-qty .make{padding-top:0;padding-bottom:0}
</style>
<script>
(function () {
    var sites = @json($sites->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values());
    var saved = @json($entries);
    var dayNames = @json(\App\Models\Runsheet::DAYS);
    var next = 0;
    var trashIcon = document.getElementById('rs_trash').innerHTML;

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>'"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]; }); }
    function siteOptions(sel) {
        return '<option value="">Select site</option>' + sites.map(function (s) { return '<option value="' + s.id + '"' + (String(s.id) === String(sel == null ? '' : sel) ? ' selected' : '') + '>' + esc(s.name) + '</option>'; }).join('');
    }
    function notice(msg) {
        var n = document.getElementById('rs_notice'); n.textContent = msg; n.style.display = 'block';
        clearTimeout(n._t); n._t = setTimeout(function () { n.style.display = 'none'; }, 4500);
    }
    function refresh(day) {
        var box = document.querySelector('.entries[data-day="' + day + '"]'), rows = box.querySelectorAll('.rs-entry');
        box.querySelector('.empty-day').style.display = rows.length ? 'none' : 'block';
        rows.forEach(function (r, i) { r.querySelector('.rs-num').textContent = i + 1; });
        box.closest('.rs-day-card').querySelector('.day-count').textContent = rows.length ? rows.length + (rows.length === 1 ? ' tour' : ' tours') : 'No tours';
    }

    function add(day, d, after) {
        d = d || {};
        var box = document.querySelector('.entries[data-day="' + day + '"]'), i = next++, w = document.createElement('div');
        w.className = 'rs-entry';
        w.innerHTML =
            '<input type="hidden" name="entries[' + i + '][id]" value="' + esc(d.id || '') + '">' +
            '<input type="hidden" name="entries[' + i + '][day_of_week]" value="' + day + '">' +
            '<div class="rs-row"><span class="rs-num"></span>' +
            '<div><label>Tour name</label><input class="input" name="entries[' + i + '][tour_name]" value="' + esc(d.tour_name || '') + '" placeholder="Perimeter patrol" required></div>' +
            '<div><label>Site</label><select class="select" name="entries[' + i + '][site_id]" required>' + siteOptions(d.site_id) + '</select></div>' +
            '<div><label title="How many tours at this site, then click Create">Qty</label><div class="rs-qty"><input type="number" min="1" max="50" value="1" class="input qty"><button type="button" class="btn btn-sm make" title="Create this many tours for this site">Create</button></div></div>' +
            '<div><label>Start <small>(optional)</small></label><input type="time" class="input" name="entries[' + i + '][start_time]" value="' + esc((d.start_time || '').substring(0, 5)) + '"></div>' +
            '<div><label>End <small>(optional)</small></label><input type="time" class="input" name="entries[' + i + '][end_time]" value="' + esc((d.end_time || '').substring(0, 5)) + '"></div>' +
            '<div><label>&nbsp;</label><button type="button" class="btn btn-sm btn-icon btn-danger remove" title="Remove tour">' + trashIcon + '</button></div></div>';
        if (after && after.parentNode === box) { after.after(w); } else { box.appendChild(w); }

        // Tour name follows the site ("Runsheet (Monday Site name)") until the person types their own.
        var nameEl = w.querySelector('[name$="[tour_name]"]'), siteEl = w.querySelector('select');
        var auto = function () { var s = siteEl.value ? siteEl.options[siteEl.selectedIndex].text.trim() : ''; return 'Runsheet (' + [dayNames[day], s].filter(Boolean).join(' ') + ')'; };
        var isAuto = function () { return !nameEl.value.trim() || /^Runsheet \(.*\)$/.test(nameEl.value.trim()); };
        if (!(d.tour_name || '').length || d.autoName) nameEl.value = auto();
        siteEl.addEventListener('change', function () { if (isAuto()) nameEl.value = auto(); });

        // the Create and delete buttons take the exact height of the inputs next to them
        var h = nameEl.offsetHeight;
        if (h) { ['.make', '.remove'].forEach(function (q) { var el = w.querySelector(q); el.style.height = h + 'px'; if (q === '.remove') el.style.width = h + 'px'; }); }

        w.querySelector('.make').addEventListener('click', function () {
            var qEl = w.querySelector('.qty'), q = Math.min(50, Math.max(1, parseInt(qEl.value || 1, 10)));
            if (!siteEl.value || !nameEl.value.trim()) { notice('Select the site and enter the tour name first, then click Create.'); return; }
            if (q < 2) { notice('Enter a Qty of 2 or more to create extra tours for this site.'); return; }
            var copy = { tour_name: nameEl.value.trim(), site_id: siteEl.value, start_time: w.querySelector('[name$="[start_time]"]').value, end_time: w.querySelector('[name$="[end_time]"]').value, autoName: /^Runsheet \(.*\)$/.test(nameEl.value.trim()) };
            var anchor = w; for (var k = 1; k < q; k++) { anchor = add(day, copy, anchor); }
            qEl.value = 1; notice(q + ' tours are ready for this site. Set the start / end time of each tour.');
        });
        w.querySelector('.remove').addEventListener('click', function () { w.remove(); refresh(day); });
        refresh(day);
        return w;
    }

    document.querySelectorAll('.add-entry').forEach(function (b) { b.addEventListener('click', function () { add(Number(b.dataset.day)); }); });
    saved.forEach(function (e) { add(Number(e.day_of_week), e); });
})();
</script>
@endsection
