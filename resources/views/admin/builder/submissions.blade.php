@extends('layouts.app')
@php $module = $item->module(); @endphp
@section('title', $item->name.' · Answers')
@section('content')
@include('admin.builder._answer-styles')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / @can($module.'.fill')<a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a>@else<span>{{ $item->name }}</span>@endcan / <span>Answers</span></div>
        <h1>Answers <span class="badge badge-info no-dot" style="vertical-align:middle">{{ number_format($submissions->total()) }}</span></h1>
        <p>{{ $item->name }} · dropdown answers show the current name of the record that was picked.</p>
    </div>
    <div class="flex items-center gap-3 wrap">
        @can($module.'.fill')<a href="{{ route('admin.'.$module.'.show', $item) }}" class="btn"><x-icon name="plus" /> New answer</a>@endcan
        <a href="{{ route('admin.'.$module.'.submissions.pdf', $item) }}" class="btn btn-primary"><x-icon name="pdf" /> Download PDF</a>
        <a href="{{ route('admin.'.$module.'.submissions.export', $item) }}" class="btn"><x-icon name="arrow-right" /> Download CSV</a>
    </div>
</div>
@if ($item->needs_approval)
<div class="tabs">
    <a href="{{ route('admin.'.$module.'.submissions', $item) }}" class="{{ $status ? '' : 'active' }}">All ({{ $counts->sum() }})</a>
    @foreach (\App\Models\DynamicSubmission::STATUSES as $key => $label)
        <a href="{{ route('admin.'.$module.'.submissions', [$item, 'status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
    @endforeach
</div>
@endif
<div class="card">
    @if ($submissions->isEmpty())
        <div class="empty"><x-icon name="layers" /><h4>{{ $status ? 'Nothing '.$status : 'No answers yet' }}</h4><p>Answers appear here as people submit the {{ $item->isReport() ? 'report' : 'form' }}.</p></div>
    @else
    <div class="table-wrap">
        <table class="table cards">
            <thead><tr><th>Answer</th><th>Submitted by</th>@if ($item->needs_approval)<th>Status</th>@endif @foreach ($item->fields as $f)<th>{{ $f->label }}</th>@endforeach<th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($submissions as $s)
                @php
                    $name = $s->user?->name ?? 'Unknown';
                    $ini = collect(explode(' ', trim($name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                    $viewUrl = route('admin.'.$module.'.submissions.show', [$item, $s]);
                @endphp
                <tr>
                    <td class="cell-first"><a href="{{ $viewUrl }}"><strong>#{{ $s->id }}</strong></a>
                        <small class="dim" style="display:block" title="{{ $s->created_at->format('d M Y H:i:s') }}">{{ $s->created_at->format('d M Y, H:i') }}</small></td>
                    <td data-label="By"><div class="ans-by"><span class="ans-avatar">{{ $ini }}</span><div><strong>{{ $name }}</strong><small>{{ $s->created_at->diffForHumans() }}</small></div></div></td>
                    @if ($item->needs_approval)<td data-label="Status">@include('admin.builder._status')</td>@endif
                    @foreach ($item->fields as $f)
                        @php $v = $s->data[$f->key] ?? null; @endphp
                        <td data-label="{{ $f->label }}">
                            @if ($f->type === 'file')
                                @php $files = \App\Models\DynamicField::filesOf($v); @endphp
                                @if ($files)
                                    <a class="ans-chip" href="{{ $viewUrl }}" title="{{ collect($files)->pluck('name')->implode(', ') }}">
                                        @if (count($files) > 1){{ count($files) }} files@else{{ pathinfo($files[0]['name'] ?? '', PATHINFO_EXTENSION) ?: 'file' }} · {{ \Illuminate\Support\Str::limit(pathinfo($files[0]['name'] ?? '', PATHINFO_FILENAME), 18) }}@endif
                                    </a>
                                @else<span class="dim">—</span>@endif
                            @elseif ($f->type === 'group')
                                @if (empty($v))<span class="dim">—</span>@else<a class="ans-chip" href="{{ $viewUrl }}">{{ count($v) }} {{ \Illuminate\Support\Str::plural('entry', count($v)) }}</a>@endif
                            @elseif ($f->type === 'checkbox')
                                <span class="badge {{ $v ? 'badge-success' : 'badge-muted' }}">{{ $v ? 'Yes' : 'No' }}</span>
                            @elseif ($f->type === 'select' || $f->type === 'multiselect')
                                @if ($f->display($v) === '')<span class="dim">—</span>@else<span class="ans-pill" style="padding:2px 10px;font-size:12.5px"><span class="ans-clip">{{ $f->display($v) }}</span></span>@endif
                            @else
                                @if ($f->display($v) === '')<span class="dim">—</span>@else<span class="ans-clip" title="{{ $f->display($v) }}">{{ $f->display($v) }}</span>@endif
                            @endif
                        </td>
                    @endforeach
                    <td class="cell-actions"><div class="actions">
                        <a href="{{ $viewUrl }}" class="btn btn-sm" title="View"><x-icon name="eye" /> {{ $item->needs_approval && $s->isPending() ? 'Review' : 'View' }}</a>
                        <a href="{{ route('admin.'.$module.'.submissions.pdf.one', [$item, $s]) }}" class="btn btn-sm btn-icon" title="Download PDF"><x-icon name="pdf" /></a>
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
