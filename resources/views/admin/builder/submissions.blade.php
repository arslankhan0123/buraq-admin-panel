@extends('layouts.app')
@php $module = $item->module(); @endphp
@section('title', $item->name.' · Answers')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / <a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a> / <span>Answers</span></div>
        <h1>Answers</h1>
        <p>Dropdown answers show the current name of the record that was picked.</p>
    </div>
    <div class="flex items-center gap-3 wrap">
        <a href="{{ route('admin.'.$module.'.submissions.export', $item) }}" class="btn"><x-icon name="arrow-right" /> Download CSV</a>
    </div>
</div>
<div class="card">
    @if ($submissions->isEmpty())
        <div class="empty"><x-icon name="layers" /><h4>No answers yet</h4><p>Answers appear here as people submit the form.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Submitted</th><th>By</th>@foreach ($item->fields as $f)<th>{{ $f->label }}</th>@endforeach<th></th></tr></thead>
            <tbody>
            @foreach ($submissions as $s)
                <tr>
                    <td class="muted">{{ $s->created_at->format('d M Y H:i') }}</td>
                    <td>{{ $s->user?->name ?? '—' }}</td>
                    @foreach ($item->fields as $f)<td>
                        @if ($f->type === 'file' && ! empty($s->data[$f->key]['path']))
                            <a href="{{ route('admin.'.$module.'.submissions.file', [$item, $s, $f->key]) }}">{{ $s->data[$f->key]['name'] }}</a>
                        @else{{ $f->display($s->data[$f->key] ?? null) }}@endif
                    </td>@endforeach
                    <td><div class="actions">
                        <a href="{{ route('admin.'.$module.'.submissions.show', [$item, $s]) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>
                        @can($module.'.delete')
                        <form method="POST" action="{{ route('admin.'.$module.'.submissions.destroy', [$item, $s]) }}" data-confirm="Delete this answer?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>@endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $submissions->links() }}
    @endif
</div>
@endsection
