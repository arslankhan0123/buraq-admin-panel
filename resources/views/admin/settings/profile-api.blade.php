@extends('layouts.app')
@section('title', 'Profile API')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Choose which parts of the employee profile the mobile app shows, and which the employee may change.</p></div></div>
@include('admin.settings._tabs')

@php
    $pretty = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $auth = 'Authorization: Bearer <token from /login>';
@endphp

@if ($detected->isNotEmpty())
    <div class="alert alert-warning"><x-icon name="info" /><span>{{ $detected->count() }} new {{ \Illuminate\Support\Str::plural('column', $detected->count()) }} in the database: {{ $detected->pluck('key')->implode(', ') }}. New fields go to the app until you switch them off (Worker Info → More details).</span></div>
@endif

<form method="POST" action="{{ route('admin.settings.profile-api.update') }}" id="af-form">
    @csrf @method('PUT')
    <nav class="pp-tabs" aria-label="Profile tabs">
        @foreach ($catalog as $t)
            <a href="#{{ $t['key'] }}" data-af-tab="{{ $t['key'] }}"><x-icon :name="$icons[$t['key']]" /> {{ $t['title'] }} <span class="af-count"></span></a>
        @endforeach
    </nav>

    @foreach ($catalog as $t)
        <div data-af-panel="{{ $t['key'] }}">
            <div class="af-bar">
                <p class="muted">Ticked = the app gets it. Everything stays visible here in the panel.</p>
                <button type="button" class="btn btn-sm" data-af-all="1">Show whole tab</button>
                <button type="button" class="btn btn-sm" data-af-all="0">Hide whole tab</button>
            </div>
            @foreach ($t['sections'] as $s)
                @php
                    $rows = $s['kind'] === 'list'
                        ? [['key' => $s['key'], 'label' => $s['title'], 'name' => $s['name'] ?? null, 'type' => 'list', 'required' => false, 'editable' => $s['editable'], 'detected' => false]]
                        : $s['fields'];
                    $sectionOff = in_array($s['key'], $offSections, true);
                @endphp
                <section class="card pp-card" data-af-section>
                    <label class="checkbox af-head"><input type="checkbox" data-af-master> <h3>{{ $s['title'] }}</h3> <span class="af-count badge badge-muted no-dot"></span></label>
                    <div class="af-grid">
                        @foreach ($rows as $f)
                            <div class="af-field">
                                <input type="hidden" name="known[]" value="{{ $f['key'] }}">
                                <label class="checkbox">
                                    <input type="checkbox" name="show[]" value="{{ $f['key'] }}" data-af-show @checked(! $sectionOff && ! in_array($f['key'], $hidden, true))>
                                    <span><b>{{ $f['label'] }}</b>@if ($f['required']) <i title="Required">*</i>@endif @if ($f['detected'])<span class="badge badge-warning no-dot">new</span>@endif
                                        <small>{{ $f['type'] }}@if ($f['name']) · <code>{{ $f['name'] }}</code>@endif</small></span>
                                </label>
                                @if ($f['editable'])
                                    <label class="af-edit"><input type="checkbox" name="edit[]" value="{{ $f['key'] }}" @checked(! in_array($f['key'], $locked, true)) aria-label="{{ $f['label'] }}: the employee can change it"><span class="on">{{ $f['key'] === 'certificates' ? 'Can add' : ($f['key'] === 'items' ? 'Can sign' : 'Can edit') }}</span><span class="off">View only</span></label>
                                @else
                                    <span class="af-edit is-fixed"><span>View only</span></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($s['key'] === 'office')<p class="hint" style="margin-top:12px">Internal notes are never sent to the app.</p>@endif
                </section>
            @endforeach
        </div>
    @endforeach

    <div class="af-save card">
        <strong id="af-total"></strong><span class="muted" id="af-dirty" hidden>Not saved yet</span>
        <button class="btn btn-primary"><x-icon name="check" /> Save selection</button>
    </div>
</form>
<script>
(function () {
    var form = document.getElementById('af-form'), q = function (root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };
    function on(boxes) { return boxes.filter(function (b) { return b.checked; }).length; }
    function sync() {
        q(form, '[data-af-section]').forEach(function (s) {
            var b = q(s, '[data-af-show]'), n = on(b), m = s.querySelector('[data-af-master]');
            m.checked = n > 0; m.indeterminate = n > 0 && n < b.length;
            s.querySelector('.af-count').textContent = n + ' / ' + b.length;
            s.classList.toggle('is-off', n === 0);
            b.forEach(function (x) { x.closest('.af-field').classList.toggle('is-off', !x.checked); });
        });
        q(form, '[data-af-panel]').forEach(function (p) {
            var b = q(p, '[data-af-show]');
            form.querySelector('[data-af-tab="' + p.dataset.afPanel + '"] .af-count').textContent = on(b) + '/' + b.length;
        });
        var all = q(form, '[data-af-show]');
        document.getElementById('af-total').textContent = on(all) + ' of ' + all.length + ' go to the app';
    }
    function open(key) {
        if (!form.querySelector('[data-af-panel="' + key + '"]')) key = q(form, '[data-af-panel]')[0].dataset.afPanel;
        q(form, '[data-af-panel]').forEach(function (p) { p.hidden = p.dataset.afPanel !== key; });
        q(form, '[data-af-tab]').forEach(function (a) { a.classList.toggle('active', a.dataset.afTab === key); });
    }
    form.addEventListener('click', function (e) {
        var a = e.target.closest('[data-af-tab]'), all = e.target.closest('[data-af-all]');
        if (a) { e.preventDefault(); open(a.dataset.afTab); history.replaceState(null, '', '#' + a.dataset.afTab); }
        if (all) { q(all.closest('[data-af-panel]'), '[data-af-show]').forEach(function (b) { b.checked = all.dataset.afAll === '1'; }); changed(); }
    });
    function changed() { document.getElementById('af-dirty').hidden = false; sync(); }
    form.addEventListener('change', function (e) {
        if (e.target.matches('[data-af-master]')) q(e.target.closest('[data-af-section]'), '[data-af-show]').forEach(function (b) { b.checked = e.target.checked; });
        changed();
    });
    form.addEventListener('submit', function () { try { sessionStorage.setItem('af-tab', location.hash); } catch (e) {} });
    var start = location.hash;
    try { start = start || sessionStorage.getItem('af-tab') || ''; sessionStorage.removeItem('af-tab'); } catch (e) {}
    sync(); open(start.slice(1));
})();
</script>

<div class="card" style="margin-top:18px">
    <div class="card-head"><div><h3>Mobile preview</h3><p>How the app draws the form from the API reply. Pick an employee to see their saved values filled in.</p></div><x-icon name="user" style="width:20px;color:var(--accent)" /></div>
    <div class="card-body">
        <div class="mp-wrap">
            <div>
                <label for="mp_user" class="hint">Employee</label>
                <select id="mp_user" class="input" style="max-width:320px">
                    @foreach ($people as $p)<option value="{{ route('admin.settings.profile-api.preview', $p) }}">{{ $p->name }}</option>@endforeach
                </select>
                <p class="hint" style="margin:14px 0 6px">When the employee taps Save, the app posts only the fields they changed. Here is that body (nothing is saved from this preview):</p>
                <pre class="cmd-output" id="mp_payload">{ }</pre>
                <p class="hint">Empty fields = the data is not stored yet. Greyed fields = read only (set by HR).</p>
            </div>
            <div class="mp-phone"><div class="mp-notch"></div><div class="mp-screen" id="mp_screen"><p style="padding:30px;text-align:center;color:#94a3b8">Loading…</p></div></div>
        </div>
    </div>
</div>

<details class="card acc" style="margin-top:18px">
    <summary class="card-head acc-head"><div><h3>For the app developer</h3><p>The four endpoints and an example reply. Base URL <code>{{ $baseUrl }}</code> · header <code>{{ $auth }}</code></p></div><span class="acc-chev"><x-icon name="chevron-down" /></span></summary>
    <div class="card-body">
                <ol class="dim" style="margin:0;padding-left:18px;line-height:1.9">
                    <li>The profile screen calls <code>GET /profile/show</code>, which has labels and values only. On Edit the app calls <code>GET /profile/form</code>.</li>
                    <li>The reply lists every tab, its sections and their fields (<code>tabs</code> → <code>sections</code> → <code>fields</code>). Each field already carries the user's saved <code>value</code>; anything not stored yet is <code>null</code> and shows as empty.</li>
                    <li>The app draws the form from <code>type</code>, <code>label</code>, <code>options</code> and <code>required</code>, and skips fields with <code>editable: false</code> (shown read only). A <code>tags</code> field is a list of texts.</li>
                    <li>Fields with <code>sensitive: true</code> (account number, SIN...) come masked, for example <code>•••• 4821</code>. A masked value that is sent back is ignored, so only a newly typed one is saved.</li>
                    <li>On Update the app calls <code>POST /profile/update</code> with the values grouped by tab. Every field carries its input <code>name</code>, e.g. <code>bankDetails[account_number]</code>. Missing or empty fields keep their stored value; <code>clear_fields</code> empties one on purpose. The data is written to the user's profile (visible on Users → Employee profile) and the updated form is returned.</li>
                </ol>
                @foreach ([['GET', '/profile/show', 'The whole profile for reading: tabs, sections, labels and values.'], ['GET', '/profile/form', 'Every field with its type, options and saved value, to draw the edit form.'], ['POST', '/profile/update', 'Saves the form (JSON, or multipart with files). Missing or empty fields keep their value.'], ['PUT', '/profile/password', 'Changes the password: current_password, password, password_confirmation.']] as [$m, $path, $about])
                    <div class="pf-row"><div><strong><span class="badge {{ $m === 'GET' ? 'badge-success' : 'badge-warning' }} no-dot">{{ $m }}</span> {{ $path }}</strong><small>{{ $about }}</small></div></div>
                @endforeach

                <h5 style="margin:16px 0 6px">Example reply of GET /profile/form (shortened)</h5>
                <pre class="cmd-output">{{ $pretty(['status' => 'Success', 'message' => 'Profile form fetched.', 'data' => ['form' => $sample]]) }}</pre>

                <h5 style="margin:16px 0 6px">Example POST /profile/update</h5>
                <pre class="cmd-output">curl -X POST {{ $baseUrl }}/profile/update \
  -H "Authorization: Bearer &lt;token&gt;" -H "Accept: application/json" \
  -d "workerInfo[city]=Calgary" -d "bankDetails[bank_name]=Sample Bank"</pre>
                <p class="hint" style="margin:8px 0 0">Errors use the usual shape: <code>422</code> with the same path, e.g. <code>errors["bankDetails.bank_name"]</code>.</p>
    </div>
</details>
<style>
.mp-wrap{display:grid;grid-template-columns:minmax(0,1fr) 390px;gap:28px;align-items:start}
@media(max-width:1000px){.mp-wrap{grid-template-columns:1fr}}
.mp-phone{width:360px;max-width:100%;margin:0 auto;border:10px solid #0b0f14;border-radius:42px;background:#0b0f14;box-shadow:0 20px 50px rgba(0,0,0,.45);position:relative}
.mp-notch{position:absolute;top:0;left:50%;transform:translateX(-50%);width:110px;height:22px;background:#0b0f14;border-radius:0 0 14px 14px;z-index:2}
.mp-screen{background:#f1f5f9;color:#0f172a;border-radius:30px;height:690px;overflow-y:auto;font:14px/1.4 system-ui,sans-serif;padding-bottom:20px}
.mp-top{background:linear-gradient(135deg,#0ea5a4,#0f766e);color:#fff;padding:38px 18px 16px}
.mp-top h4{margin:0;font-size:17px}.mp-top small{opacity:.85}
.mp-bar{height:6px;border-radius:9px;background:rgba(255,255,255,.3);margin-top:10px;overflow:hidden}.mp-bar i{display:block;height:100%;background:#fff}
.mp-sec{margin:12px 12px 0;background:#fff;border-radius:14px;padding:12px 14px;box-shadow:0 1px 3px rgba(15,23,42,.08)}
.mp-sec h5{margin:0 0 8px;font-size:13px;color:#0f766e;text-transform:uppercase;letter-spacing:.04em}

.mp-tab{margin:18px 14px 0;font-weight:700;font-size:16px;color:#0f172a}
.mp-f{margin-bottom:10px}.mp-f label{display:block;font-size:12px;color:#475569;margin-bottom:3px}
.mp-f input,.mp-f textarea,.mp-f select{width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:9px;padding:8px 10px;font:inherit;background:#fff;color:#0f172a}
.mp-f input:disabled,.mp-f textarea:disabled,.mp-f select:disabled{background:#eef2f6;color:#64748b}
.mp-file{border:1px dashed #94a3b8;border-radius:9px;padding:8px 10px;font-size:12.5px;color:#475569;background:#f8fafc}
.mp-save{display:block;margin:14px 12px 0;width:calc(100% - 24px);border:0;border-radius:12px;padding:12px;background:#0f766e;color:#fff;font-weight:600;font-size:15px}
</style>
<script>
(function () {
    var sel = document.getElementById('mp_user'), screen = document.getElementById('mp_screen'), out = document.getElementById('mp_payload');
    if (!sel || !sel.options.length) { screen.innerHTML = '<p style="padding:30px;text-align:center;color:#94a3b8">No employees yet.</p>'; return; }
    var changed = {};
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    function show() { out.textContent = JSON.stringify(changed, null, 2); }
    function input(f, dis) {
        var v = f.value == null ? '' : f.value, d = dis ? ' disabled' : '', n = ' data-key="' + esc(f.key) + '" data-tab="' + esc(f.name.split('[')[0]) + '"';
        if (f.type === 'file') return '<div class="mp-file">' + (v ? '📎 File attached (.' + esc(v.extension) + ')' : '⬆ Tap to choose a file') + '</div>';
        if (f.type === 'tags') return '<input type="text" value="' + esc((f.value || []).join(', ')) + '" placeholder="Separate with commas"' + d + n + '>';
        if (f.type === 'textarea') return '<textarea rows="3"' + d + n + '>' + esc(v) + '</textarea>';
        if (f.type === 'select') {
            var o = '<option value="">Select…</option>';
            (f.options || []).forEach(function (x) { o += '<option value="' + esc(x.value) + '"' + (String(x.value) === String(v) ? ' selected' : '') + '>' + esc(x.label) + '</option>'; });
            return '<select' + d + n + '>' + o + '</select>';
        }
        var t = {date: 'date', email: 'email', number: 'number'}[f.type] || 'text';
        return '<input type="' + t + '" value="' + esc(v) + '"' + d + n + '>';
    }
    function draw(data) {
        var form = data.form, h = '<div class="mp-top"><small>My profile</small><h4>' + esc(data.name) + '</h4><small>' + form.completion + '% complete · ' + form.missing_fields + ' details missing</small><div class="mp-bar"><i style="width:' + form.completion + '%"></i></div></div>';
        form.tabs.forEach(function (t) {
            h += '<div class="mp-tab">' + esc(t.title) + '</div>';
            t.sections.forEach(function (s) {
            h += '<div class="mp-sec"><h5>' + esc(s.title) + (s.editable ? '' : ' · view only') + '</h5>';
            s.fields.forEach(function (f) { h += '<div class="mp-f"><label>' + esc(f.label) + (f.required ? ' *' : '') + '</label>' + input(f, !(s.editable && f.editable)) + '</div>'; });
            (s.rows || []).forEach(function (r) { h += '<div class="mp-file" style="margin-bottom:6px">' + esc(r.name) + ' · ' + esc(r.status_label || r.status) + '</div>'; });
            if (s.kind === 'list' && s.editable) h += '<div class="mp-file">+ Add certificate</div>';
            h += '</div>';
            });
        });
        screen.innerHTML = h + '<button type="button" class="mp-save">Save</button>';
        changed = {}; show();
        screen.querySelectorAll('[data-key]').forEach(function (el) {
            el.addEventListener('input', function () { (changed[el.dataset.tab] = changed[el.dataset.tab] || {})[el.dataset.key] = el.value; show(); });
        });
    }
    function load() {
        fetch(sel.value, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(draw);
    }
    sel.addEventListener('change', load); load();
})();
</script>
@endsection
