@extends('layouts.app')
@php
    $isReport = $type === 'report';
    $module = $isReport ? 'reports' : 'forms';
    $title = $isReport ? 'Reports' : 'Forms';
@endphp
@section('title', $title)
@section('content')
<div class="page-head">
    <div><h1>{{ $title }}</h1><p>{{ $isReport ? 'Filterable reports built from your modules. Open one to run it and download the result.' : 'Custom forms. Open one to fill it in; dropdowns always show the latest records.' }}</p></div>
    <div class="flex items-center gap-3 wrap">
        @can($module.'.create')<a href="{{ route('admin.'.$module.'.create') }}" class="btn btn-primary"><x-icon name="plus" /> Build {{ $isReport ? 'report' : 'form' }}</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search by name"></div>
        <button class="btn">Search</button>
    </form>
    @if ($items->isEmpty())
        <div class="empty"><x-icon name="{{ $isReport ? 'trend' : 'layers' }}" /><h4>No {{ strtolower($title) }} yet</h4><p>Build your first {{ $isReport ? 'report' : 'form' }} to get started.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr>
                <th>Name</th>
                <th>{{ $isReport ? 'Data' : 'Inputs' }}</th>
                @unless ($isReport)<th>Submissions</th>@endunless
                <th>Status</th><th class="text-right">Actions</th>
            </tr></thead>
            <tbody>
            @foreach ($items as $item)
                <tr>
                    <td><strong><a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a></strong>
                        @if ($item->description)<small class="dim" style="display:block">{{ \Illuminate\Support\Str::limit($item->description, 80) }}</small>@endif</td>
                    <td class="muted">@if ($isReport){{ \App\Support\Builder\Sources::exists($item->data_source) ? \App\Support\Builder\Sources::get($item->data_source)['label'] : '—' }} · {{ $item->fields_count }} {{ \Illuminate\Support\Str::plural('filter', $item->fields_count) }}@else{{ $item->fields_count }}@endif</td>
                    @unless ($isReport)<td><span class="badge badge-info no-dot">{{ $item->submissions_count }}</span></td>@endunless
                    <td><span class="badge {{ $item->isActive() ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($item->status) }}</span></td>
                    <td><div class="actions">
                        <a href="{{ route('admin.'.$module.'.show', $item) }}" class="btn btn-sm" title="{{ $isReport ? 'Run' : 'Fill in' }}"><x-icon name="{{ $isReport ? 'arrow-right' : 'eye' }}" /> {{ $isReport ? 'Run' : 'Open' }}</a>
                        @if (! $isReport)
                            @can('forms.submissions')<a href="{{ route('admin.forms.submissions', $item) }}" class="btn btn-sm" title="Submissions">Answers</a>@endcan
                        @endif
                        @can($module.'.edit')<a href="{{ route('admin.'.$module.'.edit', $item) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endcan
                        @can($module.'.delete')
                        <form method="POST" action="{{ route('admin.'.$module.'.destroy', $item) }}" data-confirm="Delete {{ $item->name }}{{ $isReport ? '' : ' and all its submissions' }}?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
    @endif
</div>
@endsection
