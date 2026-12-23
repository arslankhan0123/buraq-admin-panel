@extends('layouts.app')
@section('title', $item->name)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.reports.index') }}">Reports</a> / <span>{{ $item->name }}</span></div>
        <h1>{{ $item->name }}</h1>
        @if ($item->description)<p>{{ $item->description }}</p>@endif
    </div>
    <div class="flex items-center gap-3 wrap">
        @if ($rows)<a href="{{ route('admin.reports.pdf', ['dynamic' => $item, 'f' => $input]) }}" class="btn btn-primary"><x-icon name="pdf" /> Download PDF</a>@endif
        @if ($rows)<a href="{{ route('admin.reports.export', ['dynamic' => $item, 'f' => $input]) }}" class="btn"><x-icon name="arrow-right" /> Download CSV</a>@endif
        @can('reports.edit')<a href="{{ route('admin.reports.edit', $item) }}" class="btn"><x-icon name="edit" /> Edit report</a>@endcan
    </div>
</div>
@unless ($item->isActive())<div class="alert alert-warning" style="margin-bottom:16px">This report is inactive, so only people who can edit reports see it.</div>@endunless

@if ($item->fields->isNotEmpty())
<form method="GET" class="card" style="margin-bottom:18px">
    <input type="hidden" name="run" value="1">
    <div class="card-body form-grid">
        @foreach ($item->fields as $field)
            @include('admin.builder._input', ['field' => $field, 'name' => 'f['.$field->key.']', 'value' => $input[$field->key] ?? null])
        @endforeach
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.reports.show', $item) }}" class="btn btn-ghost">Reset</a>
        <button class="btn btn-primary"><x-icon name="search" /> Run report</button>
    </div>
</form>
@endif

<div class="card">
    @if ($rows === null)
        <div class="empty"><x-icon name="trend" /><h4>Fill in the filters</h4><p>Choose the required filters and press Run report.</p></div>
    @elseif ($rows->isEmpty())
        <div class="empty"><x-icon name="search" /><h4>No results</h4><p>Nothing matches these filters.</p></div>
    @else
    <div class="card-body" style="padding-bottom:0"><span class="muted">{{ number_format($rows->total()) }} {{ \Illuminate\Support\Str::plural('row', $rows->total()) }}</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr>@foreach ($columns as $col)<th>{{ $col['label'] }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $rows->links() }}
    @endif
</div>
@endsection
