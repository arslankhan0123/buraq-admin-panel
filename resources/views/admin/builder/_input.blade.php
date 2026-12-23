{{-- One input of a form, or one filter of a report. Expects $field, $name (input name) and $value. --}}
@php
    $id = 'in_'.$field->key;
    $errKey = str_replace(['[', ']'], ['.', ''], $name);
    $err = $errors->first($errKey) ?: $errors->first($errKey.'.*');
    // The "Location" input follows the company picked in the same form: the page carries "id => address".
    $fillAttrs = '';
    if ($field->followsCompany()) {
        $link = $field->form->companyLocation();
        $map = \App\Support\Builder\Sources::locations('companies', array_keys($link[1]->choices()));
        $fillAttrs = 'data-fill-from="in_'.e($link[1]->key).'" data-fill-map="'.e(json_encode($map, JSON_UNESCAPED_UNICODE)).'"';
    }
@endphp
<div class="field {{ in_array($field->type, ['textarea', 'group'], true) ? 'span-2' : '' }}">
    @if ($field->type === 'checkbox')
        <label class="checkbox" style="margin-top:26px">
            <input type="hidden" name="{{ $name }}" value="0">
            <input type="checkbox" name="{{ $name }}" value="1" @checked($value) > {{ $field->label }}@if ($field->required) <span style="color:var(--pink)">*</span>@endif
        </label>
    @else
        <label for="{{ $id }}">{{ $field->label }} @if ($field->required)<span style="color:var(--pink)">*</span>@endif</label>
        @switch($field->type)
            @case('textarea')
                <textarea id="{{ $id }}" name="{{ $name }}" class="textarea" placeholder="{{ $field->placeholder }}" {!! $fillAttrs !!}>{{ $value }}</textarea>
                @break
            @case('select')
                @if ($fillAttrs)
                    <input id="{{ $id }}" name="{{ $name }}" type="text" class="input" value="{{ $value }}" placeholder="{{ $field->placeholder ?: 'Filled in from the company' }}" {!! $fillAttrs !!}>
                    @break
                @endif
                @php $choices = $field->choices(); @endphp
                <select id="{{ $id }}" name="{{ $name }}" class="select">
                    <option value="">{{ $field->required ? 'Select…' : ($field->placeholder ?: 'Any / none') }}</option>
                    @foreach ($choices as $v => $l)
                        <option value="{{ $v }}" @selected((string) $value === (string) $v)>{{ $l }}</option>
                    @endforeach
                </select>
                @if (! $choices)<span class="hint">No options available yet.</span>@endif
                @break
            @case('multiselect')
                @php $chosen = array_map('strval', (array) $value); $choices = $field->choices(); @endphp
                <select id="{{ $id }}" name="{{ $name }}[]" class="select" multiple size="{{ min(6, max(3, count($choices))) }}">
                    @foreach ($choices as $v => $l)
                        <option value="{{ $v }}" @selected(in_array((string) $v, $chosen, true))>{{ $l }}</option>
                    @endforeach
                </select>
                <span class="hint">Hold Ctrl (or ⌘) to pick more than one.</span>
                @break
            @case('file')
                <input id="{{ $id }}" name="{{ $name }}{{ $field->multiple ? '[]' : '' }}" type="file" class="input" @if ($field->multiple) multiple @endif accept=".{{ str_replace(',', ',.', \App\Models\DynamicField::FILE_TYPES) }}">
                <span class="hint">@if ($field->multiple)You can select up to {{ \App\Models\DynamicField::FILE_MAX_FILES }} files at once. @endif Max {{ \App\Models\DynamicField::FILE_MAX_KB / 1024 }} MB each. jpg, png, pdf, doc, xls, csv, txt, zip.</span>
                @break
            @case('group')
                @php
                    $cols = $field->columnList();
                    $rowsIn = is_array($value) ? array_values($value) : [];
                    if (! $field->multiple) { $rowsIn = array_slice($rowsIn, 0, 1); }
                    if (! $rowsIn) { $rowsIn = [[]]; } // start with one empty entry
                    $gid = 'grp_'.$field->key;
                @endphp
                <div class="group-input" id="{{ $gid }}" data-group-input data-name="{{ $name }}" data-max="{{ $field->multiple ? \App\Models\DynamicField::GROUP_MAX_ROWS : 1 }}">
                    <div class="group-rows" data-rows>
                        @foreach ($rowsIn as $r => $row)
                            @include('admin.builder._group-row', ['cols' => $cols, 'name' => $name, 'index' => $r, 'row' => $row, 'single' => ! $field->multiple])
                        @endforeach
                    </div>
                    <template data-row-template>@include('admin.builder._group-row', ['cols' => $cols, 'name' => $name, 'index' => '__i__', 'row' => [], 'single' => ! $field->multiple])</template>
                    @if ($field->multiple)
                    <button type="button" class="btn btn-sm" data-add-entry><x-icon name="plus" /> Add entry</button>
                    @endif
                </div>
                @once
                <script>
                document.addEventListener('click', function (e) {
                    var add = e.target.closest('[data-add-entry]'), del = e.target.closest('[data-remove-entry]');
                    if (!add && !del) return;
                    var box = e.target.closest('[data-group-input]'), rows = box.querySelector('[data-rows]');
                    function renumber() {
                        var name = box.dataset.name;
                        rows.querySelectorAll('[data-entry]').forEach(function (entry, i) {
                            entry.querySelector('[data-entry-no]').textContent = i + 1;
                            entry.querySelectorAll('[data-cell]').forEach(function (el) { el.name = name + '[' + i + '][' + el.dataset.cell + ']'; });
                        });
                        var addBtn = box.querySelector('[data-add-entry]'); if (addBtn) addBtn.disabled = rows.children.length >= Number(box.dataset.max);
                    }
                    if (add) {
                        var html = box.querySelector('[data-row-template]').innerHTML.replace(/__i__/g, rows.children.length);
                        rows.insertAdjacentHTML('beforeend', html);
                        var first = rows.lastElementChild.querySelector('[data-cell]'); if (first) first.focus();
                    } else {
                        var entry = del.closest('[data-entry]');
                        if (rows.children.length > 1) entry.remove();
                        else entry.querySelectorAll('[data-cell]').forEach(function (el) { el.value = ''; });
                    }
                    renumber();
                });
                </script>
                @endonce
                @break
            @default
                <input id="{{ $id }}" name="{{ $name }}" type="{{ $field->type === 'email' ? 'email' : $field->type }}" class="input"
                       value="{{ $value }}" placeholder="{{ $field->placeholder }}" @if ($field->type === 'number') step="any" @endif {!! $fillAttrs !!}>
        @endswitch
    @endif
    @if ($field->help)<span class="hint">{{ $field->help }}</span>@endif
    @if ($err)<span class="error">{{ $err }}</span>@endif
    @if ($field->isGroup())
        @foreach (collect($errors->get($errKey.'.*'))->flatten()->unique()->take(4) as $cellError)<span class="error">{{ $cellError }}</span>@endforeach
    @endif
</div>
