@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'hint' => null,
    'placeholder' => null,
    'options' => null,   // [value => label] renders a <select>
    'span' => false,
])
@php
    $id = $attributes->get('id', 'f_'.str_replace(['[', ']', '.'], '_', $name));
    $current = old($name, $value);
@endphp
<div class="field {{ $span ? 'span-2' : '' }}">
    <label for="{{ $id }}">{{ $label }} @if ($required)<span style="color:var(--pink)">*</span>@endif</label>
    @if ($options !== null)
        <select id="{{ $id }}" name="{{ $name }}" class="select" @required($required) {{ $attributes->except('id') }}>
            @foreach ($options as $optValue => $optLabel)
                <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optLabel }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" class="textarea" placeholder="{{ $placeholder }}" @required($required) {{ $attributes->except('id') }}>{{ $current }}</textarea>
    @else
        <div class="flex gap-2">
            <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" class="input"
                   value="{{ $type === 'password' ? '' : $current }}" placeholder="{{ $placeholder }}"
                   @required($required) {{ $attributes->except('id') }}>
            {{ $slot }}
        </div>
    @endif
    @if ($hint)<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
