@extends('layouts.app')
@php
    $isReport = $type === 'report';
    $module = $isReport ? 'reports' : 'forms';
    $title = $isReport ? 'Reports' : 'Forms';
@endphp
@section('title', $title)
@section('content')
<div class="page-head">
    <div><h1>{{ $title }}</h1><p>{{ $isReport ? 'Report forms that people fill in and submit (also from the mobile app), and data reports that list records with filters.' : 'Custom forms. Open one to fill it in; dropdowns always show the latest records.' }}</p></div>
    <div class="flex items-center gap-3 wrap">
        @can($module.'.create')
            <a href="{{ route('admin.'.$module.'.create') }}" class="btn btn-primary"><x-icon name="plus" /> Build {{ $isReport ? 'report form' : 'form' }}</a>
            @if ($isReport)<a href="{{ route('admin.reports.create', ['kind' => 'data']) }}" class="btn"><x-icon name="trend" /> Build data report</a>@endif
        @endcan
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
                <th>{{ $isReport ? 'Kind' : 'Inputs' }}</th>
                <th>Submissions</th>
                <th>Status</th><th class="text-right">Actions</th>
            </tr></thead>
            <tbody>
            @foreach ($items as $item)
                @php $data = $item->isData(); @endphp
                <tr>
                    <td><strong><a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a></strong>
                        @if ($item->description)<small class="dim" style="display:block">{{ \Illuminate\Support\Str::limit($item->description, 80) }}</small>@endif</td>
                    <td class="muted">
                        @if ($data)
                            <span class="badge badge-info no-dot">Data report</span> {{ \App\Support\Builder\Sources::exists($item->data_source) ? \App\Support\Builder\Sources::get($item->data_source)['label'] : '' }} · {{ $item->fields_count }} {{ \Illuminate\Support\Str::plural('filter', $item->fields_count) }}
                        @else
                            @if ($isReport)<span class="badge badge-violet no-dot">Report form</span> @endif{{ $item->fields_count }} {{ \Illuminate\Support\Str::plural('input', $item->fields_count) }}
                        @endif
                    </td>
                    <td>@if ($data)<span class="dim">—</span>@else<span class="badge badge-info no-dot">{{ $item->submissions_count }}</span>@if ($item->needs_approval && $item->pending_count) @can($module.'.submissions')<a href="{{ route('admin.'.$module.'.submissions', [$item, 'status' => 'pending']) }}" class="badge badge-warning">{{ $item->pending_count }} pending</a>@else<span class="badge badge-warning">{{ $item->pending_count }} pending</span>@endcan @endif @endif</td>
                    <td><span class="badge {{ $item->isActive() ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($item->status) }}</span></td>
                    <td><div class="actions">
                        @can($module.'.fill')<a href="{{ route('admin.'.$module.'.show', $item) }}" class="btn btn-sm">{{ $data ? 'Run' : 'Fill in' }}</a>@endcan
                        @if (! $data)
                            @can($module.'.submissions')<a href="{{ route('admin.'.$module.'.submissions', $item) }}" class="btn btn-sm" title="Submissions">Answers</a>@endcan
                        @endif
                        @can($module.'.edit')<a href="{{ route('admin.'.$module.'.edit', $item) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endcan
                        @can($module.'.delete')
                        <form method="POST" action="{{ route('admin.'.$module.'.destroy', $item) }}" data-confirm="Delete {{ $item->name }}{{ $data ? '' : ' and all its submissions' }}?">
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
