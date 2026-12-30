{{-- One input of the profile form. $name: field key; optional $fieldLabel, $span. Expects $fields, $profile, $person. --}}
@php
    $f = $fields[$name];
    $type = $f[1];
    $extra = $f[3];
    $text = $fieldLabel ?? $f[0];
    $required = in_array('required', $f[2], true);
    $raw = $profile->valueFor($name, $person);
    $value = $raw instanceof \DateTimeInterface ? $raw->format('Y-m-d') : $raw;
    $id = 'pf_'.$name;
@endphp
@if ($type === 'file')
    <div class="field {{ ($span ?? false) ? 'span-2' : '' }}">
        <label for="{{ $id }}">{{ $text }}</label>
        @if ($raw)
            <div class="pf-file">
                <a href="{{ route('admin.users.profile.file', [$person, $name]) }}" target="_blank" rel="noopener"><x-icon name="pdf" /> View current file</a>
                <label class="checkbox"><input type="checkbox" name="remove_{{ $name }}" value="1"> Remove</label>
            </div>
        @endif
        <input id="{{ $id }}" name="{{ $name }}" type="file" class="input" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx">
        @error($name)<span class="error">{{ $message }}</span>@enderror
    </div>
@elseif ($type === 'tags')
    @php $tags = old($name, $value ?? []); $tags = is_array($tags) ? $tags : explode(',', $tags); @endphp
    <div class="field {{ ($span ?? false) ? 'span-2' : '' }}">
        <label for="{{ $id }}">{{ $text }}</label>
        <div class="tag-input" data-tags="{{ $name }}">
            <input type="hidden" name="{{ $name }}" value="">
            @foreach ($tags as $t)
                <span class="tag">{{ $t }}<button type="button" aria-label="Remove {{ $t }}">×</button><input type="hidden" name="{{ $name }}[]" value="{{ $t }}"></span>
            @endforeach
            <input id="{{ $id }}" type="text" maxlength="60" placeholder="{{ $tags ? '' : 'Type a skill, press Enter' }}">
        </div>
        @foreach ([$name, $name.'.*'] as $k)@error($k)<span class="error">{{ $message }}</span>@enderror @endforeach
    </div>
@elseif ($extra['sensitive'] ?? false)
    {{-- The real value never reaches the page: only dots, and an empty box when a change is being typed. --}}
    <div class="field">
        <label for="{{ $id }}">{{ $text }}</label>
        <input id="{{ $id }}" name="{{ $name }}" type="text" class="input" autocomplete="off" value="{{ old($name) }}" placeholder="{{ $profile->masked($name) ?? 'Not set' }}" data-sensitive>
        @error($name)<span class="error">{{ $message }}</span>@enderror
    </div>
@elseif ($type === 'select')
    <x-field :name="$name" :id="$id" :label="$text" :required="$required" :value="$value" :options="\App\Support\EmployeeProfileSections::options($f, $value, auth()->user())" />
@elseif ($type === 'number')
    <x-field :name="$name" :id="$id" :label="$text" type="number" min="0" :required="$required" :value="$value" />
@else
    <x-field :name="$name" :id="$id" :label="$text" :type="$type" :required="$required" :value="$value" :span="$span ?? ($extra['span'] ?? false)" :hint="$extra['hint'] ?? null" />
@endif
