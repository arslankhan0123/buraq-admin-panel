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
    <script>document.documentElement.setAttribute('data-theme', 'dark'); /* this page is always dark */</script>
    <title>API documentation · {{ config('app.name') }}</title>
    <style>
        .docs { display: grid; grid-template-columns: 280px minmax(0, 1fr); min-height: 100vh; }
        .docs-nav { position: sticky; top: 0; height: 100vh; overflow-y: auto; padding: 22px 16px; border-right: 1px solid var(--border); background: var(--surface-solid); }
        .docs-nav h6 { margin: 18px 10px 6px; font-size: 11px; letter-spacing: .09em; text-transform: uppercase; color: var(--text-dim, var(--text-muted)); }
        .docs-nav a.nav-link { display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-radius: 8px; font-size: 13.5px; color: var(--text-muted); }
        .docs-nav a.nav-link:hover { background: var(--surface-2); color: var(--text); }
        .docs-nav a.nav-link .m { font-size: 10px; font-weight: 700; width: 38px; flex: none; }
        .docs { overflow-x: clip; }
        .docs-main { padding: 34px clamp(18px, 4vw, 56px) 80px; max-width: 1040px; min-width: 0; width: 100%; }
        .docs-main * { min-width: 0; }
        .docs-main table, .docs-main pre, .docs-main code { min-width: 0; }
        .docs-main h2 { margin: 46px 0 6px; font-size: 24px; scroll-margin-top: 20px; }
        .ep { margin: 18px 0; scroll-margin-top: 20px; }
        .ep-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 16px 20px; border-bottom: 1px solid var(--border); }
        .ep-head code { font-size: 14px; word-break: break-all; }
        .ep-body { padding: 18px 20px; display: grid; gap: 18px; grid-template-columns: minmax(0, 1fr); }
        .ep { overflow: hidden; }
        .ep-body h5 { margin: 0 0 8px; font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase; color: var(--text-muted); }
        pre.code { max-width: 100%; margin: 0; padding: 14px 16px; border-radius: 12px; border: 1px solid var(--border); background: var(--surface-2); overflow-x: auto; font: 12.5px/1.55 'JetBrains Mono', ui-monospace, monospace; color: var(--text); }
        .codewrap { position: relative; }
        .copy { position: absolute; top: 8px; right: 8px; font-size: 11px; padding: 3px 9px; border-radius: 7px; border: 1px solid var(--border); background: var(--surface-solid); color: var(--text-muted); cursor: pointer; }
        .copy:hover { color: var(--text); border-color: var(--primary); }
        table.mini { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        table.mini th { text-align: left; font-size: 11.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--text-muted); padding: 6px 10px; border-bottom: 1px solid var(--border); }
        table.mini td { padding: 8px 10px; border-bottom: 1px solid var(--border); vertical-align: top; overflow-wrap: anywhere; }
        table.mini tr:last-child td { border-bottom: 0; }
        .mnav { display: none; }
        .scrim { display: none; }
        .docs-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .docs-base { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        @media (max-width: 900px) {
            .docs { grid-template-columns: minmax(0, 1fr); }
            .mnav { display: flex; align-items: center; justify-content: space-between; gap: 10px; position: sticky; top: 0; z-index: 30; padding: 10px 16px; background: var(--surface-solid); border-bottom: 1px solid var(--border); }
            .docs-nav { position: fixed; z-index: 50; top: 0; left: 0; bottom: 0; width: min(310px, 86vw); height: 100vh; transform: translateX(-102%); transition: transform .22s ease; border-right: 1px solid var(--border); box-shadow: 20px 0 50px -20px rgba(0, 0, 0, .6); }
            body.nav-open .docs-nav { transform: none; }
            body.nav-open .scrim { display: block; position: fixed; inset: 0; z-index: 40; background: rgba(0, 0, 0, .55); }
            .docs-main { padding: 22px 16px 70px; }
            .docs-main h2 { font-size: 21px; margin-top: 34px; }
            .docs-top h1 { font-size: 24px; }
            .ep, .docs-main h2 { scroll-margin-top: 72px; }
        }
        @media (max-width: 720px) {
            .ep-head { padding: 14px 16px; gap: 8px; }
            .ep-head strong { margin-left: 0; width: 100%; order: -1; font-size: 16px; }
            .ep-body { padding: 16px; }
            pre.code { font-size: 12px; padding: 12px; }
            table.mini.stack thead { display: none; }
            table.mini.stack, table.mini.stack tbody, table.mini.stack tr, table.mini.stack td { display: block; width: 100% !important; }
            table.mini.stack tr { padding: 10px 0; border-bottom: 1px solid var(--border); }
            table.mini.stack tr:last-child { border-bottom: 0; }
            table.mini.stack td { border: 0; padding: 3px 10px; display: flex; gap: 10px; justify-content: space-between; text-align: right; }
            table.mini.stack td::before { content: attr(data-label); flex: none; font-size: 11px; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); text-align: left; }
            table.mini.stack td.first { justify-content: flex-start; text-align: left; font-weight: 600; }
            table.mini.stack td.first::before { display: none; }
        }
    </style>
</head>
<body>
<div class="ai-bg"></div>
<div class="mnav">
    <a href="{{ route('home') }}" class="brand" style="padding:0"><span class="brand-logo"><x-icon name="logo" /></span><span class="brand-name">{{ config('app.name') }} API</span></a>
    <button type="button" class="btn btn-sm" id="nav-toggle"><x-icon name="menu" /> Endpoints</button>
</div>
<div class="scrim" id="scrim"></div>
<div class="docs">
    <nav class="docs-nav" id="docs-nav">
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
        <div class="docs-top">
            <div><h1 style="margin:0 0 4px">{{ config('app.name') }} API</h1><p class="muted" style="margin:0">Mobile API · JSON over HTTPS · Bearer token</p></div>
            <div class="flex items-center gap-2">
                @if ($hasPostman)<a class="btn btn-sm" href="{{ route('api.docs.postman') }}"><x-icon name="arrow-right" /> Postman collection</a>@endif
            </div>
        </div>

        <h2 id="overview">Overview</h2>
        <div class="card"><div class="card-body" style="display:grid;gap:12px">
            <div class="docs-base"><strong>Base URL</strong> <code id="base">{{ $baseUrl }}</code> <button class="copy" style="position:static" data-copy="#base">Copy</button></div>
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
        <div class="card"><div class="table-wrap"><table class="mini stack">
            <thead><tr><th>HTTP</th><th>code</th><th>Meaning</th></tr></thead>
            <tbody>@foreach ($commonErrors as [$st, $code, $why])<tr><td class="first"><code>{{ $st }}</code></td><td data-label="Code"><code>{{ $code }}</code></td><td data-label="Meaning">{{ $why }}</td></tr>@endforeach</tbody>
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
                        <div class="table-wrap"><table class="mini stack">
                            <thead><tr><th>Name</th><th>In</th><th>Type</th><th>Required</th><th>Description</th></tr></thead>
                            <tbody>@foreach ($e['params'] as $p)
                                <tr><td class="first"><code>{{ $p['name'] }}</code></td><td data-label="In">{{ $p['in'] }}</td><td data-label="Type">{{ $p['type'] }}</td><td data-label="Required">{!! $p['required'] ? '<span style="color:var(--pink)">yes</span>' : 'no' !!}</td><td data-label="Description">{{ $p['description'] }}</td></tr>
                            @endforeach</tbody>
                        </table></div>
                    </div>
                    @endif

                    <div><h5>Example request</h5><div class="codewrap"><button class="copy" data-copy="next">Copy</button><pre class="code">{{ $curl($e) }}</pre></div></div>

                    <div><h5>Example response</h5><div class="codewrap"><button class="copy" data-copy="next">Copy</button><pre class="code">{{ $pretty($e['response']) }}</pre></div></div>

                    @if (! empty($e['errors']))
                    <div><h5>Errors</h5>
                        <div class="table-wrap"><table class="mini stack"><tbody>
                            @foreach ($e['errors'] as [$st, $code, $why])<tr><td class="first" style="width:60px"><code>{{ $st }}</code></td><td data-label="Code" style="width:210px"><code>{{ $code }}</code></td><td data-label="When">{{ $why }}</td></tr>@endforeach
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
    var toggle = document.getElementById('nav-toggle');
    function setNav(open) { document.body.classList.toggle('nav-open', open); }
    toggle.addEventListener('click', function () { setNav(!document.body.classList.contains('nav-open')); });
    document.getElementById('scrim').addEventListener('click', function () { setNav(false); });
    document.querySelectorAll('#docs-nav a.nav-link').forEach(function (a) { a.addEventListener('click', function () { setNav(false); }); });
    document.getElementById('nav-search').addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.docs-nav a[data-search]').forEach(function (a) { a.style.display = !q || a.dataset.search.indexOf(q) > -1 ? '' : 'none'; });
        document.querySelectorAll('.docs-main section[data-search]').forEach(function (s) { s.style.display = !q || s.dataset.search.indexOf(q) > -1 ? '' : 'none'; });
    });
})();
</script>
</body>
</html>
