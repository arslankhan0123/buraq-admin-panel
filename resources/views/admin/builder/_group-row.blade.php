{{-- One entry (row) of a "multiple entries" input. Expects $cols, $name, $index and $row. --}}
<div class="group-entry" data-entry>
    @if (empty($single))
    <div class="group-entry-head">
        <span class="group-no">Entry <b data-entry-no>{{ is_numeric($index) ? $index + 1 : '' }}</b></span>
        <button type="button" class="btn btn-sm btn-icon btn-danger" data-remove-entry title="Remove this entry"><x-icon name="trash" /></button>
    </div>
    @endif
    <div class="group-cells">
        @foreach ($cols as $col)
            @php $cell = $row[$col['key']] ?? null; $cname = "{$name}[{$index}][{$col['key']}]"; @endphp
            <div class="group-cell {{ $col['type'] === 'textarea' ? 'wide' : '' }}">
                <label>{{ $col['label'] }}@if (! empty($col['required'])) <span style="color:var(--pink)">*</span>@endif</label>
                @switch($col['type'])
                    @case('textarea')
                        <textarea class="textarea" name="{{ $cname }}" data-cell="{{ $col['key'] }}" rows="2">{{ $cell }}</textarea>
                        @break
                    @case('select')
                        <select class="select" name="{{ $cname }}" data-cell="{{ $col['key'] }}">
                            <option value="">Select…</option>
                            @foreach (\App\Models\DynamicField::columnChoices($col) as $v => $l)
                                <option value="{{ $v }}" @selected((string) $cell === (string) $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                        @break
                    @default
                        <input class="input" name="{{ $cname }}" data-cell="{{ $col['key'] }}" value="{{ $cell }}"
                               type="{{ ['number' => 'number', 'date' => 'date', 'time' => 'time'][$col['type']] ?? 'text' }}" @if ($col['type'] === 'number') step="any" @endif>
                @endswitch
            </div>
        @endforeach
    </div>
</div>
