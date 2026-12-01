@php $pct = $limit ? min(100, $used / $limit * 100) : 100; @endphp
<div style="min-width:220px">
    <div class="usage-row"><span>{{ $label }} used</span><strong>{{ $used }} / {{ $limit }}</strong></div>
    <div class="progress {{ $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : '') }}"><span style="width: {{ $pct }}%"></span></div>
</div>
