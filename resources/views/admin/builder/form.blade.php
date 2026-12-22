@extends('layouts.app')
@php
    $editing = $item->exists;
    $isReport = $type === 'report';
    $isData = $isReport && $kind === 'data'; // a data report (filters -> table); a fillable report works like a form
    $module = $isReport ? 'reports' : 'forms';
    $noun = $isReport ? 'report' : 'form';
    $kindLabel = $isData ? 'data report' : ($isReport ? 'report form' : 'form');
    $typeOptions = $isData ? \App\Models\DynamicField::REPORT_TYPES : \App\Models\DynamicField::FORM_TYPES;
    $sourceOptions = collect(\App\Support\Builder\Sources::definitions())->map(fn ($d) => $d['label'])->all();
    $dataSource = old('data_source', $item->data_source ?? array_key_first($sourceOptions));
@endphp
@section('title', ($editing ? 'Edit ' : 'Build ').$kindLabel)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / <span>{{ $editing ? $item->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit '.$kindLabel : 'Build a '.$kindLabel }}</h1>
    </div>
</div>

<form method="POST" action="{{ $editing ? route('admin.'.$module.'.update', $item) : route('admin.'.$module.'.store') }}" id="builder" style="max-width:920px">
    @csrf @if ($editing) @method('PUT') @endif
    <input type="hidden" name="kind" value="{{ $kind }}">

    <div class="card" style="margin-bottom:18px">
        <div class="card-body form-grid">
            <x-field name="name" label="Name" :value="$item->name" required span />
            <x-field name="description" label="Description" type="textarea" :value="$item->description" span />
            <x-field name="status" label="Status" :value="$item->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
            @if ($isData)
                <x-field name="data_source" label="Report on" :value="$dataSource" :options="$sourceOptions" required id="data_source"
                         hint="Which module's records the report lists." />
            @endif
        </div>
    </div>

    @if ($isData)
    <div class="card" style="margin-bottom:18px">
        <div class="card-body">
            <h3 style="margin:0 0 4px">Columns</h3>
            <p class="muted" style="margin:0 0 12px">Tick the columns the report shows.</p>
            <div id="columns" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px"></div>
            @error('columns')<span class="error">{{ $message }}</span>@enderror
        </div>
    </div>
    @endif

    <div class="card" style="margin-bottom:18px">
        <div class="card-body">
            <div class="flex items-center" style="justify-content:space-between;margin-bottom:12px">
                <div>
                    <h3 style="margin:0 0 4px">{{ $isData ? 'Filters' : 'Inputs' }}</h3>
                    <p class="muted" style="margin:0">{{ $isData ? 'What people can choose before running the report.' : 'The fields people fill in.' }}</p>
                </div>
                <button type="button" class="btn" id="add-field"><x-icon name="plus" /> Add {{ $isData ? 'filter' : 'input' }}</button>
            </div>
            @error('fields')<div class="alert alert-error">{{ $message }}</div>@enderror
            <div id="fields"></div>
            <div class="empty" id="no-fields" style="display:none"><h4>Nothing here yet</h4><p>Press “Add {{ $isData ? 'filter' : 'input' }}”.</p></div>
        </div>
    </div>

    <div class="form-actions">
        <a href="{{ route('admin.'.$module.'.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save '.$noun : 'Create '.$noun }}</button>
    </div>
</form>

<template id="field-template">
    <div class="builder-field" data-row>
        <div class="bf-head">
            <span data-title>New field</span>
            <div class="bf-tools">
                <button type="button" class="btn btn-sm btn-icon" data-up title="Move up"><x-icon name="arrow-left" style="transform:rotate(90deg)" /></button>
                <button type="button" class="btn btn-sm btn-icon" data-down title="Move down"><x-icon name="arrow-left" style="transform:rotate(-90deg)" /></button>
                <button type="button" class="btn btn-sm btn-icon btn-danger" data-remove title="Remove"><x-icon name="trash" /></button>
            </div>
        </div>
        <input type="hidden" data-n="id">
        <div class="form-grid">
            <div class="field"><label>Label <span style="color:var(--pink)">*</span></label><input class="input" data-n="label" required></div>
            <div class="field"><label>Type</label><select class="select" data-n="type">
                @foreach ($typeOptions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select></div>

            @unless ($isData)
            <div class="field span-2" data-file hidden>
                <label>How many files can be uploaded?</label>
                <select class="select" data-n="multiple">
                    <option value="0">Single file</option>
                    <option value="1">Multiple files (up to {{ \App\Models\DynamicField::FILE_MAX_FILES }})</option>
                </select>
                <span class="hint">With "multiple", the user picks several files or images at once (the app sends data[KEY][] once per file).</span>
            </div>
            @endunless

            @if ($isData)
            <div class="field"><label>Filters the column</label><select class="select" data-n="filter_column"></select></div>
            <div class="field"><label>Matches when the column</label><select class="select" data-n="filter_operator"></select></div>
            @endif

            <div class="field span-2" data-choice hidden>
                <label>Options come from</label>
                <select class="select" data-n="options_source">
                    <option value="static">A list I type</option>
                    <option value="module">An existing module (always up to date)</option>
                </select>
            </div>
            <div class="field span-2" data-static hidden>
                <label>Options <small class="dim">(one per line, or value|Label)</small></label>
                <textarea class="textarea" data-n="options_text" rows="4" placeholder="Option one&#10;Option two"></textarea>
                @if ($isData)<span class="hint">Leave empty to use the options of the chosen column (for example the companies list or the statuses).</span>@endif
            </div>
            <div class="field" data-module hidden>
                <label>Module</label>
                <select class="select" data-n="source_module">
                    @foreach ($sourceOptions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
                <span class="hint">New records show up here automatically.</span>
            </div>
            <div class="field" data-module hidden>
                <label class="checkbox" style="margin-top:26px"><input type="hidden" data-n="only_active" data-hidden-zero value="0"><input type="checkbox" data-n="only_active" value="1" checked> Only active records</label>
            </div>

            @unless ($isData)
            <div class="field"><label>Placeholder</label><input class="input" data-n="placeholder"></div>
            <div class="field"><label>Help text</label><input class="input" data-n="help"></div>
            <div class="field span-2"><label class="checkbox"><input type="hidden" data-n="required" data-hidden-zero value="0"><input type="checkbox" data-n="required" value="1"> Required</label></div>
            @else
            <div class="field span-2"><label class="checkbox"><input type="hidden" data-n="required" data-hidden-zero value="0"><input type="checkbox" data-n="required" value="1"> Must be filled before the report runs</label></div>
            @endunless
        </div>
        <div class="error" data-error style="margin-top:8px"></div>
    </div>
</template>

<script>
(function () {
    var isReport = @json($isData);
    var catalog = @json($catalog);
    var operatorLabels = @json(\App\Support\Builder\Sources::OPERATORS);
    var initial = @json(array_values($fields));
    var initialColumns = @json(array_values($columns));
    var serverErrors = @json($errors->getMessages());
    var holder = document.getElementById('fields');
    var tpl = document.getElementById('field-template');
    var empty = document.getElementById('no-fields');
    var sourceSel = document.getElementById('data_source');

    function currentSource() { return sourceSel ? sourceSel.value : null; }
    function cols() { return (catalog[currentSource()] || {}).columns || {}; }

    function reindex() {
        var rows = holder.querySelectorAll('[data-row]');
        empty.style.display = rows.length ? 'none' : '';
        rows.forEach(function (row, i) {
            row.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'fields[' + i + '][' + el.dataset.n + ']'; });
            var label = row.querySelector('[data-n=label]').value;
            row.querySelector('[data-title]').textContent = (i + 1) + '. ' + (label || 'New field');
        });
    }

    function fillOperators(row, keep) {
        if (!isReport) return;
        var col = cols()[row.querySelector('[data-n=filter_column]').value];
        var sel = row.querySelector('[data-n=filter_operator]');
        var ops = col ? col.operators : [];
        sel.innerHTML = ops.map(function (o) { return '<option value="' + o + '">' + operatorLabels[o] + '</option>'; }).join('');
        if (keep && ops.indexOf(keep) > -1) sel.value = keep;
    }

    function fillColumns(row, keep) {
        if (!isReport) return;
        var sel = row.querySelector('[data-n=filter_column]'), c = cols();
        sel.innerHTML = Object.keys(c).map(function (k) { return '<option value="' + k + '">' + c[k].label + '</option>'; }).join('');
        if (keep && c[keep]) sel.value = keep;
    }

    function toggle(row) {
        var type = row.querySelector('[data-n=type]').value;
        var choice = type === 'select' || type === 'multiselect';
        var src = row.querySelector('[data-n=options_source]').value;
        var col = isReport ? cols()[row.querySelector('[data-n=filter_column]').value] : null;
        // A report filter on a relation/enum column already knows its options.
        var colKnows = col && (col.type === 'relation' || col.type === 'enum');
        row.querySelector('[data-choice]').hidden = !choice;
        var fileBox = row.querySelector('[data-file]');
        if (fileBox) fileBox.hidden = type !== 'file';
        row.querySelector('[data-static]').hidden = !(choice && src === 'static');
        row.querySelectorAll('[data-module]').forEach(function (e) { e.hidden = !(choice && src === 'module'); });
        var hint = row.querySelector('[data-static] .hint');
        if (hint) hint.style.display = colKnows ? '' : 'none';
    }

    function addRow(data) {
        data = data || {};
        var row = tpl.content.firstElementChild.cloneNode(true);
        holder.appendChild(row);
        fillColumns(row, data.filter_column);
        fillOperators(row, data.filter_operator);

        row.querySelectorAll('[data-n]').forEach(function (el) {
            var v = data[el.dataset.n];
            if (v === undefined || v === null) return;
            if (el.type === 'checkbox') el.checked = !!Number(v);
            else if (el.hasAttribute('data-hidden-zero')) return;
            else if (el.dataset.n !== 'filter_column' && el.dataset.n !== 'filter_operator') el.value = v;
        });
        toggle(row);

        row.addEventListener('input', function () { reindex(); });
        row.querySelector('[data-n=type]').addEventListener('change', function () { toggle(row); });
        row.querySelector('[data-n=options_source]').addEventListener('change', function () { toggle(row); });
        if (isReport) row.querySelector('[data-n=filter_column]').addEventListener('change', function () { fillOperators(row); toggle(row); });
        row.querySelector('[data-remove]').addEventListener('click', function () { row.remove(); reindex(); });
        row.querySelector('[data-up]').addEventListener('click', function () { if (row.previousElementSibling) holder.insertBefore(row, row.previousElementSibling); reindex(); });
        row.querySelector('[data-down]').addEventListener('click', function () { if (row.nextElementSibling) holder.insertBefore(row.nextElementSibling, row); reindex(); });
        reindex();
        return row;
    }

    function renderColumns(selected) {
        var box = document.getElementById('columns');
        if (!box) return;
        var c = cols();
        box.innerHTML = '';
        Object.keys(c).forEach(function (k) {
            var l = document.createElement('label');
            l.className = 'checkbox';
            var cb = document.createElement('input');
            cb.type = 'checkbox'; cb.name = 'columns[]'; cb.value = k;
            cb.checked = selected.length ? selected.indexOf(k) > -1 : true;
            l.appendChild(cb); l.appendChild(document.createTextNode(' ' + c[k].label));
            box.appendChild(l);
        });
    }

    document.getElementById('add-field').addEventListener('click', function () {
        var r = addRow({ type: 'text' }); r.querySelector('[data-n=label]').focus();
    });

    if (sourceSel) {
        renderColumns(initialColumns);
        sourceSel.addEventListener('change', function () {
            renderColumns([]);
            holder.querySelectorAll('[data-row]').forEach(function (row) { fillColumns(row); fillOperators(row); toggle(row); });
        });
    }

    initial.forEach(addRow);
    reindex();

    // Show server-side validation errors next to the right input.
    Object.keys(serverErrors).forEach(function (k) {
        var m = k.match(/^fields\.(\d+)\./);
        if (!m) return;
        var row = holder.querySelectorAll('[data-row]')[Number(m[1])];
        if (row) row.querySelector('[data-error]').textContent += serverErrors[k][0] + ' ';
    });
})();
</script>
@endsection
