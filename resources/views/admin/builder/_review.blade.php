{{-- The approval of one answer: the decision, or the form to take it. Expects $item and $submission. --}}
@php $module = $item->module(); @endphp
@if (! $submission->isPending())
    <div class="alert {{ $submission->status === 'approved' ? 'alert-success' : 'alert-error' }}">
        <x-icon name="{{ $submission->status === 'approved' ? 'check' : 'x' }}" />
        <span><strong>{{ $submission->statusLabel() }}</strong> by {{ $submission->reviewer?->name ?? 'a removed user' }}, {{ $submission->reviewed_at?->format('d M Y, H:i') }}
            @if ($submission->review_note)<br>{!! nl2br(e($submission->review_note)) !!}@endif</span>
    </div>
@else
    <form method="POST" action="{{ route('admin.'.$module.'.submissions.review', [$item, $submission]) }}" class="card" id="review" style="margin-bottom:18px" enctype="multipart/form-data" data-confirm="Save this decision? It cannot be changed afterwards.">
        @csrf
        <div class="card-body">
            <h3 style="margin:0 0 4px">Approve or deny</h3>
            <p class="muted" style="margin:0 0 16px">Your name and the time are saved with the decision.</p>
            <div class="form-grid">
                @foreach ($item->approverFields() as $field)
                    @include('admin.builder._input', ['field' => $field, 'name' => 'data['.$field->key.']', 'value' => old('data.'.$field->key)])
                @endforeach
                <x-field name="note" label="Note" type="textarea" span hint="The person who sent the request sees this note." />
            </div>
            @error('decision')<span class="error">{{ $message }}</span>@enderror
        </div>
        <div class="card-body form-actions" style="border-top:1px solid var(--border)">
            <button class="btn btn-danger" name="decision" value="denied"><x-icon name="x" /> Deny</button>
            <button class="btn btn-primary" name="decision" value="approved"><x-icon name="check" /> Approve</button>
        </div>
    </form>
@endif
