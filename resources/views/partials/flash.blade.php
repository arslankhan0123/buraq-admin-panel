@foreach (['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'info'] as $type => $icon)
    @if (session($type))
        <div class="alert alert-{{ $type }}" role="status">
            <x-icon :name="$icon" /><span>{{ session($type) }}</span>
        </div>
    @endif
@endforeach
@if ($errors->any() && ! ($hideErrorSummary ?? false))
    <div class="alert alert-error" role="alert">
        <x-icon name="alert" /><span>Please fix the highlighted fields and try again.</span>
    </div>
@endif
