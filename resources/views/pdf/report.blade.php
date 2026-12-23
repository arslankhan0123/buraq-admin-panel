<div class="card">
    <div class="card-title">Results</div>
    @if (empty($rows))
        <span class="muted">No records matched.</span>
    @else
        <table class="data">
            <tr><th style="width:24px">#</th>@foreach ($columns as $c)<th>{{ $c['label'] }}</th>@endforeach</tr>
            @foreach ($rows as $i => $row)
                <tr><td class="muted">{{ $i + 1 }}</td>@foreach ($row as $cell)<td>{{ is_array($cell) ? implode(', ', $cell) : $cell }}</td>@endforeach</tr>
            @endforeach
        </table>
        @if (! empty($truncated))<p class="muted">Only the first {{ count($rows) }} rows are included. Use "Download CSV" for everything.</p>@endif
    @endif
</div>
