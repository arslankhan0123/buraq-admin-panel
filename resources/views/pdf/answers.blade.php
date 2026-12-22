@if ($submissions->isEmpty())
    <div class="card"><span class="muted">No answers yet.</span></div>
@endif
@foreach ($submissions as $submission)
    @include('pdf._answer', ['item' => $item, 'submission' => $submission, 'single' => $single])
@endforeach
@if (! empty($truncated))
    <p class="muted">Only the newest {{ $submissions->count() }} answers are included. Use "Download CSV" for the full list.</p>
@endif
