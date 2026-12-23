@extends('layouts.app')
@section('title', 'Profile API')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>What the mobile app can read and send for an employee's profile. This page always follows the live profile columns.</p></div></div>
@include('admin.settings._tabs')

@php
    $pretty = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $auth = 'Authorization: Bearer <token from /login>';
@endphp

<div class="grid grid-2" style="gap:18px;align-items:start">
    <div>
        <div class="card" style="margin-bottom:18px">
            <div class="card-head"><div><h3>How it works</h3><p>One dynamic form per employee, like forms and reports.</p></div><x-icon name="layers" style="width:20px;color:var(--accent)" /></div>
            <div class="card-body">
                <ol class="dim" style="margin:0;padding-left:18px;line-height:1.9">
                    <li>The app calls <code>GET /profile/form</code> with the user's token.</li>
                    <li>The reply lists every section and field. Each field already carries the user's saved <code>value</code>; anything not stored yet is <code>null</code> and shows as empty.</li>
                    <li>The app draws the form from <code>type</code>, <code>label</code>, <code>options</code> and <code>required</code>, and skips fields with <code>editable: false</code> (shown read only).</li>
                    <li>On submit the app calls <code>POST /profile/form</code> with only the fields it wants to save. The data is written to the user's profile (visible on Users → Profile) and the updated form is returned.</li>
                </ol>
                <p class="hint" style="margin:12px 0 0">Add a column to the <code>employee_profiles</code> table and it appears here, in the app form and on the admin profile page (under “More details”) without any code change.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3>Endpoints</h3><p>Base URL <code>{{ $baseUrl }}</code> · header <code>{{ $auth }}</code></p></div><x-icon name="cpu" style="width:20px;color:var(--accent)" /></div>
            <div class="card-body">
                <div class="pf-row"><div><strong><span class="badge badge-success no-dot">GET</span> /profile/form</strong><small>The form with the user's values filled in.</small></div></div>
                <div class="pf-row"><div><strong><span class="badge badge-warning no-dot">POST</span> /profile/form</strong><small>Send the fields to save (JSON, or multipart when uploading a file). Fields you leave out stay as they are; send an empty value to clear one. For a file use the field key as the file part, or <code>remove_&lt;key&gt;=1</code> to delete it.</small></div></div>
                <div class="pf-row"><div><strong><span class="badge badge-success no-dot">GET</span> /profile/files/{key}</strong><small>Downloads the user's own uploaded file (the <code>url</code> inside a file field's value).</small></div></div>

                <h5 style="margin:16px 0 6px">Example reply of GET /profile/form (shortened)</h5>
                <pre class="cmd-output">{{ $pretty(['status' => 'Success', 'message' => 'Profile form fetched.', 'data' => ['form' => $sample]]) }}</pre>

                <h5 style="margin:16px 0 6px">Example POST /profile/form</h5>
                <pre class="cmd-output">curl -X POST {{ $baseUrl }}/profile/form \
  -H "Authorization: Bearer &lt;token&gt;" -H "Accept: application/json" \
  -d first_name=Sara -d phone="+92 300 1234567" -d city=Lahore</pre>
                <p class="hint" style="margin:8px 0 0">Errors use the usual shape: <code>422</code> with <code>errors.&lt;key&gt;</code>.</p>
            </div>
        </div>
    </div>

    <div>
        @if ($detected->isNotEmpty())
            <div class="card" style="margin-bottom:18px;border-color:rgba(251,191,36,.35)">
                <div class="card-head"><div><h3>{{ $detected->count() }} new {{ \Illuminate\Support\Str::plural('column', $detected->count()) }} detected</h3><p>Added to the database after the standard fields. Shown in the app form automatically.</p></div></div>
                <div class="card-body">{{ $detected->pluck('key')->map(fn ($k) => '‹'.$k.'›')->implode('  ') }}</div>
            </div>
        @endif

        <div class="card">
            <div class="card-head"><div><h3>All profile fields</h3><p>{{ $total }} fields the app can receive.</p></div></div>
            <div class="card-body" style="padding:0">
                <div class="table-wrap">
                    <table class="table tight">
                        <thead><tr><th>Key</th><th>Label</th><th>Type</th><th>App can edit</th></tr></thead>
                        @foreach ($sections as $s)
                            <tbody>
                                <tr><td colspan="4" class="dim" style="background:rgba(255,255,255,.03)"><strong>{{ $s['title'] }}</strong>@unless ($s['editable']) · read only in the app (set by HR)@endunless</td></tr>
                                @foreach ($s['fields'] as $f)
                                    <tr>
                                        <td><code>{{ $f['key'] }}</code>@if ($f['detected']) <span class="badge badge-warning no-dot">new</span>@endif</td>
                                        <td>{{ $f['label'] }}</td>
                                        <td>{{ $f['type'] }}@if ($f['options']) <small class="dim">({{ collect($f['options'])->pluck('value')->implode(' / ') }})</small>@endif</td>
                                        <td>{{ $f['editable'] ? 'Yes' : 'No' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </div>
        </div>
        <p class="hint" style="margin-top:10px">Pay slips, policies, tax documents and quiz attempts are not part of this form.</p>
    </div>
</div>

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
        var v = f.value == null ? '' : f.value, d = dis ? ' disabled' : '', n = ' data-key="' + esc(f.key) + '"';
        if (f.type === 'file') return '<div class="mp-file">' + (v ? '📎 File attached (.' + esc(v.extension) + ')' : '⬆ Tap to choose a file') + '</div>';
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
        form.sections.forEach(function (s) {
            h += '<div class="mp-sec"><h5>' + esc(s.title) + (s.editable ? '' : ' · view only') + '</h5>';
            s.fields.forEach(function (f) { h += '<div class="mp-f"><label>' + esc(f.label) + (f.required ? ' *' : '') + '</label>' + input(f, !(s.editable && f.editable)) + '</div>'; });
            h += '</div>';
        });
        screen.innerHTML = h + '<button type="button" class="mp-save">Save</button>';
        changed = {}; show();
        screen.querySelectorAll('[data-key]').forEach(function (el) {
            el.addEventListener('input', function () { changed[el.dataset.key] = el.value; show(); });
        });
    }
    function load() {
        fetch(sel.value, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(draw);
    }
    sel.addEventListener('change', load); load();
})();
</script>
@endsection
