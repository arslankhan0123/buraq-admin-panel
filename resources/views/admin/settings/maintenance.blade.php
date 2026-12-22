@extends('layouts.app')
@section('title', 'Maintenance')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Run the everyday maintenance commands without opening a terminal.</p></div></div>
@include('admin.settings._tabs')

@if (session('command_result'))
    @php $r = session('command_result'); @endphp
    <div class="card" style="margin-bottom:18px">
        <div class="card-head">
            <div><h3>{{ $r['label'] }} — {{ $r['ok'] ? 'done' : 'failed' }}</h3><p><code>{{ $r['command'] }}</code></p></div>
            <x-icon :name="$r['ok'] ? 'check' : 'x'" style="width:20px;color:{{ $r['ok'] ? 'var(--accent)' : '#f87171' }}" />
        </div>
        <div class="card-body"><pre class="cmd-output">{{ $r['output'] }}</pre></div>
    </div>
@endif

<div class="maint-grid">
    @foreach ($groups as $group)
        <div class="card">
            <div class="card-head"><div><h3>{{ $group['title'] }}</h3></div></div>
            <div class="card-body maint-list">
                @foreach ($group['items'] as $key => $item)
                    <form method="POST" action="{{ route('admin.settings.maintenance.run', $key) }}" class="maint-item"
                          @isset($item['confirm']) data-confirm="{{ $item['confirm'] }}" @endisset>
                        @csrf
                        <div><strong>{{ $item['label'] }}</strong><small class="dim"><code>{{ $item['command'] }}</code> · {{ $item['hint'] }}</small></div>
                        <button class="btn btn-sm {{ ! empty($item['primary']) ? 'btn-primary' : '' }}" data-busy>Run</button>
                    </form>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
<script>
document.querySelectorAll('.maint-item').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        // the global data-confirm handler may cancel this submit; only show "Running…" if it did not
        setTimeout(function () {
            if (e.defaultPrevented) return;
            var b = f.querySelector('button'); b.disabled = true; b.textContent = 'Running…';
        }, 0);
    });
});
</script>
@endsection
