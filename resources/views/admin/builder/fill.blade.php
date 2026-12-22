@extends('layouts.app')
@php $module = $item->module(); @endphp
@section('title', $item->name)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / <span>{{ $item->name }}</span></div>
        <h1>{{ $item->name }}</h1>
        @if ($item->description)<p>{{ $item->description }}</p>@endif
    </div>
    <div class="flex items-center gap-3 wrap">
        @can($module.'.submissions')<a href="{{ route('admin.'.$module.'.submissions', $item) }}" class="btn">View answers</a>@endcan
        @can($module.'.edit')<a href="{{ route('admin.'.$module.'.edit', $item) }}" class="btn"><x-icon name="edit" /> Edit {{ $item->isReport() ? 'report' : 'form' }}</a>@endcan
    </div>
</div>
@unless ($item->isActive())<div class="alert alert-warning" style="max-width:860px;margin-bottom:16px">This {{ $item->isReport() ? 'report' : 'form' }} is inactive, so only people who can edit forms see it. Nobody can submit it.</div>@endunless
@if ($item->needs_approval)<div class="alert alert-info" style="max-width:860px"><x-icon name="info" /><span>Your request is sent for approval.</span></div>@endif
<form method="POST" action="{{ route('admin.'.$module.'.submit', $item) }}" class="card" style="max-width:860px" enctype="multipart/form-data">
    @csrf
    <div class="card-body form-grid">
        @foreach ($item->userFields() as $field)
            @include('admin.builder._input', ['field' => $field, 'name' => 'data['.$field->key.']', 'value' => old('data.'.$field->key)])
        @endforeach
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <button class="btn btn-primary" @disabled(! $item->isActive())><x-icon name="send" /> Submit</button>
    </div>
</form>
@if ($mine->isNotEmpty())
<div class="card" style="max-width:860px;margin-top:18px">
    <div class="card-body" style="padding-bottom:6px"><h3 style="margin:0">Your latest requests</h3></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Request</th><th>Status</th><th>Decided by</th><th>Note</th></tr></thead>
            <tbody>
            @foreach ($mine as $s)
                <tr>
                    <td><strong>#{{ $s->id }}</strong><small class="dim" style="display:block">{{ $s->created_at->format('d M Y, H:i') }}</small></td>
                    <td>@include('admin.builder._status')</td>
                    <td>{{ $s->reviewer?->name ?? '—' }}</td>
                    <td>{{ $s->review_note ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
