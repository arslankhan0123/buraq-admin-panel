@php
    $methodClass = ['GET' => 'badge-success', 'POST' => 'badge-info', 'PUT' => 'badge-warning', 'DELETE' => 'badge-danger'];
    $pretty = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    // Builds the curl example of one endpoint.
    $curl = function (array $e) use ($baseUrl) {
        $path = preg_replace('/\{id\}/', '1', $e['path']);
        $url = $baseUrl.'/'.$path.(isset($e['query_example']) ? '?'.$e['query_example'] : '');
        $lines = ['curl -X '.$e['method'].' "'.$url.'"', '  -H "Accept: application/json"'];
        if ($e['auth']) { $lines[] = '  -H "Authorization: Bearer YOUR_TOKEN"'; }
        if (($e['body_type'] ?? null) === 'multipart') {
            foreach ($e['body'] as $k => $v) {
                $lines[] = '  -F "'.$k.'='.$v.'"';
            }
        } elseif (isset($e['body'])) {
            $lines[] = '  -H "Content-Type: application/json"';
            $lines[] = "  -d '".json_encode($e['body'], JSON_UNESCAPED_SLASHES)."'";
        }
        return implode(" \\\n", $lines);
    };
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.theme-head')
    <title>API documentation · {{ config('app.name') }}</title>
    <style>
        .docs { display: grid; grid-template-columns: 280px minmax(0, 1fr); min-height: 100vh; }
        .docs-nav { position: sticky; top: 0; height: 100vh; overflow-y: auto; padding: 22px 16px; border-right: 1px solid var(--border); background: var(--surface-solid); }
        .docs-nav h6 { margin: 18px 10px 6px; font-size: 11px; letter-spacing: .09em; text-transform: uppercase; color: var(--text-dim, var(--text-muted)); }
        .docs-nav a.nav-link { display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-radius: 8px; font-size: 13.5px; color: var(--text-muted); }
        .docs-nav a.nav-link:hover { background: var(--surface-2); color: var(--text); }
        .docs-nav a.nav-link .m { font-size: 10px; font-weight: 700; width: 38px; flex: none; }
        .docs-main { padding: 34px clamp(18px, 4vw, 56px) 80px; max-width: 1040px; }
        .docs-main h2 { margin: 46px 0 6px; font-size: 24px; scroll-margin-top: 20px; }
        .ep { margin: 18px 0; scroll-margin-top: 20px; }
        .ep-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 16px 20px; border-bottom: 1px solid var(--border); }
        .ep-head code { font-size: 14px; word-break: break-all; }
        .ep-body { padding: 18px 20px; display: grid; gap: 18px; }
        .ep-body h5 { margin: 0 0 8px; font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase; color: var(--text-muted); }
        pre.code { margin: 0; padding: 14px 16px; border-radius: 12px; border: 1px solid var(--border); background: var(--surface-2); overflow-x: auto; font: 12.5px/1.55 'JetBrains Mono', ui-monospace, monospace; color: var(--text); }
        .codewrap { position: relative; }
        .copy { position: absolute; top: 8px; right: 8px; font-size: 11px; padding: 3px 9px; border-radius: 7px; border: 1px solid var(--border); background: var(--surface-solid); color: var(--text-muted); cursor: pointer; }
        .copy:hover { color: var(--text); border-color: var(--primary); }
        table.mini { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        table.mini th { text-align: left; font-size: 11.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--text-muted); padding: 6px 10px; border-bottom: 1px solid var(--border); }
        table.mini td { padding: 8px 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
        table.mini tr:last-child td { border-bottom: 0; }
        .topbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .base { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        @media (max-width: 900px) { .docs { grid-template-columns: 1fr; } .docs-nav { position: static; height: auto; border-right: 0; border-bottom: 1px solid var(--border); } }
    </style>
</head>
<body>
<div class="ai-bg"></div>
<div class="docs">
    <nav class="docs-nav">
        <a href="{{ route('home') }}" class="brand" style="padding:0 6px 10px"><span class="brand-logo"><x-icon name="logo" /></span><span class="brand-name">{{ config('app.name') }}</span></a>
        <input class="input" id="nav-search" placeholder="Search endpoints…" autocomplete="off" style="margin:8px 0 4px">
        <h6>Start</h6>
        <a class="nav-link" href="#overview">Overview</a>
        <a class="nav-link" href="#format">Response format</a>
        <a class="nav-link" href="#errors">Errors</a>
        @foreach ($groups as $gi => $group)
            <h6>{{ $group['name'] }}</h6>
            @foreach ($group['endpoints'] as $ei => $e)
                <a class="nav-link" href="#e-{{ $gi }}-{{ $ei }}" data-search="{{ strtolower($e['title'].' '.$e['path'].' '.$group['name']) }}">
                    <span class="m" style="color:var(--{{ ['GET' => 'success', 'POST' => 'accent', 'PUT' => 'warning', 'DELETE' => 'danger'][$e['method']] ?? 'text-muted' }})">{{ $e['method'] }}</span>{{ $e['title'] }}
                </a>
            @endforeach
        @endforeach
    </nav>

    <main class="docs-main">
        <div class="topbar">
            <div><h1 style="margin:0 0 4px">{{ config('app.name') }} API</h1><p class="muted" style="margin:0">Mobile API · JSON over HTTPS · Bearer token</p></div>
            <div class="flex items-center gap-2">
                @if ($hasPostman)<a class="btn btn-sm" href="{{ route('api.docs.postman') }}"><x-icon name="arrow-right" /> Postman collection</a>@endif
                <button type="button" class="btn btn-sm btn-icon" id="theme" title="Light / dark"><x-icon name="sun" /></button>
            </div>
        </div>

        <h2 id="overview">Overview</h2>
        <div class="card"><div class="card-body" style="display:grid;gap:12px">
            <div class="base"><strong>Base URL</strong> <code id="base">{{ $baseUrl }}</code> <button class="copy" style="position:static" data-copy="#base">Copy</button></div>
            <div>Send <code>Accept: application/json</code> on every request. Sign in with <a href="#e-0-0">Login</a>, then send the token as <code>Authorization: Bearer YOUR_TOKEN</code>. Tokens last 90 days.</div>
            <div>Any active user can use the API. Forms and Reports also need the matching permission, given in the admin panel under Users → Permissions.</div>
            <div>Send files with <code>multipart/form-data</code>; everything else as JSON. Date and time values use ISO 8601.</div>
        </div></div>

        <h2 id="format">Response format</h2>
        <p class="muted">Every response, success or error, has the same shape.</p>
        <div class="codewrap"><pre class="code">{
  "status": "Success",
  "message": "Companies fetched.",
  "data": {
    "count": 1,
    "companies": [ ... ],
    "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
  }
}</pre></div>
        <ul class="muted" style="line-height:1.8">
            <li><code>status</code> is <code>"Success"</code> or <code>"Error"</code>.</li>
            <li><code>message</code> is a short sentence you can show to the user.</li>
            <li><code>data</code> is an object named after the module. Lists give <code>count</code>, the list and <code>pagination</code>; a single record sits under its own name. It is <code>{}</code> when there is nothing to return.</li>
        </ul>
        <div class="codewrap"><pre class="code">{ "status": "Error", "message": "The email field is required.", "code": "validation_failed",
  "errors": { "email": ["The email field is required."] } }</pre></div>

        <h2 id="errors">Errors</h2>
        <p class="muted">Errors have no <code>data</code>. <code>code</code> is for your app to react to; <code>errors</code> appears on 422.</p>
        <div class="card"><div class="table-wrap"><table class="mini">
            <thead><tr><th>HTTP</th><th>code</th><th>Meaning</th></tr></thead>
            <tbody>@foreach ($commonErrors as [$st, $code, $why])<tr><td><code>{{ $st }}</code></td><td><code>{{ $code }}</code></td><td>{{ $why }}</td></tr>@endforeach</tbody>
        </table></div></div>

        @foreach ($groups as $gi => $group)
            <h2 id="g-{{ $gi }}">{{ $group['name'] }}</h2>
            <p class="muted" style="margin:0">{{ $group['intro'] }}</p>

            @foreach ($group['endpoints'] as $ei => $e)
            <section class="card ep" id="e-{{ $gi }}-{{ $ei }}" data-search="{{ strtolower($e['title'].' '.$e['path'].' '.$group['name']) }}">
                <div class="ep-head">
                    <span class="badge {{ $methodClass[$e['method']] ?? 'badge-muted' }} no-dot">{{ $e['method'] }}</span>
                    <code>/api/{{ $e['path'] }}</code>
                    <strong style="margin-left:auto">{{ $e['title'] }}</strong>
                    @if ($e['auth'])<span class="badge badge-violet no-dot">Bearer token</span>@else<span class="badge badge-muted no-dot">Public</span>@endif
                    @if (! empty($e['permission']))<span class="badge badge-warning no-dot">needs {{ $e['permission'] }}</span>@endif
                </div>
                <div class="ep-body">
                    <p style="margin:0">{{ $e['description'] }}</p>

                    @if ($e['params'])
                    <div><h5>Parameters</h5>
                        <div class="table-wrap"><table class="mini">
                            <thead><tr><th>Name</th><th>In</th><th>Type</th><th>Required</th><th>Description</th></tr></thead>
                            <tbody>@foreach ($e['params'] as $p)
                                <tr><td><code>{{ $p['name'] }}</code></td><td>{{ $p['in'] }}</td><td>{{ $p['type'] }}</td><td>{!! $p['required'] ? '<span style="color:var(--pink)">yes</span>' : 'no' !!}</td><td>{{ $p['description'] }}</td></tr>
                            @endforeach</tbody>
                        </table></div>
                    </div>
                    @endif

                    <div><h5>Example request</h5><div class="codewrap"><button class="copy" data-copy="next">Copy</button><pre class="code">{{ $curl($e) }}</pre></div></div>

                    <div><h5>Example response</h5><div class="codewrap"><button class="copy" data-copy="next">Copy</button><pre class="code">{{ $pretty($e['response']) }}</pre></div></div>

                    @if (! empty($e['errors']))
                    <div><h5>Errors</h5>
                        <div class="table-wrap"><table class="mini"><tbody>
                            @foreach ($e['errors'] as [$st, $code, $why])<tr><td style="width:60px"><code>{{ $st }}</code></td><td style="width:210px"><code>{{ $code }}</code></td><td>{{ $why }}</td></tr>@endforeach
                        </tbody></table></div>
                    </div>
                    @endif
                </div>
            </section>
            @endforeach
        @endforeach
    </main>
</div>
<script>
(function () {
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var target = b.dataset.copy === 'next' ? b.nextElementSibling : document.querySelector(b.dataset.copy);
            var text = target.textContent.trim();
            var done = function () { var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1200); };
            if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); }
            else { var a = document.createElement('textarea'); a.value = text; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); done(); }
        });
    });
    document.getElementById('theme').addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('buraq-theme', next); } catch (e) {}
    });
    document.getElementById('nav-search').addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.docs-nav a[data-search]').forEach(function (a) { a.style.display = !q || a.dataset.search.indexOf(q) > -1 ? '' : 'none'; });
        document.querySelectorAll('.docs-main section[data-search]').forEach(function (s) { s.style.display = !q || s.dataset.search.indexOf(q) > -1 ? '' : 'none'; });
    });
})();
</script>
</body>
</html>
