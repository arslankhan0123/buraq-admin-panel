{{-- Label/value grid, two pairs per row. $rows: [['label','value' (text) or 'html', 'wide' => bool]] --}}
@php
    $rows = collect($rows);
    $lines = [];
    $pair = [];
    foreach ($rows as $r) {
        if ($r['wide'] ?? false) {
            if ($pair) { $lines[] = $pair; $pair = []; }
            $lines[] = [$r];
        } else {
            $pair[] = $r;
            if (count($pair) === 2) { $lines[] = $pair; $pair = []; }
        }
    }
    if ($pair) { $lines[] = $pair; }
@endphp
<table class="kv">
    @foreach ($lines as $i => $line)
        <tr class="{{ $loop->last ? 'last' : '' }}">
            @foreach ($line as $r)
                <td class="l">{{ $r['label'] }}</td>
                @if ($r['wide'] ?? false)
                    <td class="v" colspan="3">{!! $r['html'] ?? e($r['value'] ?? '') !!}</td>
                @else
                    <td class="v">{!! $r['html'] ?? e($r['value'] ?? '') !!}</td>
                @endif
            @endforeach
            @if (count($line) === 1 && ! ($line[0]['wide'] ?? false))<td class="l"></td><td class="v"></td>@endif
        </tr>
    @endforeach
</table>
