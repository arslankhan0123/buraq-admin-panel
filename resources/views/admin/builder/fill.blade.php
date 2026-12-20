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
<form method="POST" action="{{ route('admin.'.$module.'.submit', $item) }}" class="card" style="max-width:860px" enctype="multipart/form-data">
    @csrf
    <div class="card-body form-grid">
        @foreach ($item->fields as $field)
            @include('admin.builder._input', ['field' => $field, 'name' => 'data['.$field->key.']', 'value' => old('data.'.$field->key)])
        @endforeach
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <button class="btn btn-primary" @disabled(! $item->isActive())><x-icon name="send" /> Submit</button>
    </div>
</form>
@endsection
