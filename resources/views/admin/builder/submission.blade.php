@extends('layouts.app')
@php $module = $item->module(); @endphp
@section('title', $item->name.' · Answer #'.$submission->id)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / <a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a> / <a href="{{ route('admin.'.$module.'.submissions', $item) }}">Answers</a> / <span>#{{ $submission->id }}</span></div>
        <h1>Answer #{{ $submission->id }}</h1>
        <p>Submitted by {{ $submission->user?->name ?? 'unknown' }} on {{ $submission->created_at->format('d M Y H:i') }}</p>
    </div>
    <div class="flex items-center gap-3 wrap">
        <a href="{{ route('admin.'.$module.'.submissions', $item) }}" class="btn btn-ghost"><x-icon name="arrow-left" /> Back to answers</a>
        @can($module.'.delete')
        <form method="POST" action="{{ route('admin.'.$module.'.submissions.destroy', [$item, $submission]) }}" data-confirm="Delete this answer?">
            @csrf @method('DELETE') <button class="btn btn-danger"><x-icon name="trash" /> Delete</button>
        </form>
        @endcan
    </div>
</div>
<div class="card" style="max-width:860px">
    <div class="card-body" style="display:grid;gap:20px">
        @foreach ($item->fields as $f)
            @php $value = $submission->data[$f->key] ?? null; @endphp
            <div>
                <div class="muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px">{{ $f->label }}</div>
                @if ($f->type === 'file')
                    @if (! empty($value['path']))
                        @php
                            $fileUrl = route('admin.'.$module.'.submissions.file', [$item, $submission, $f->key]);
                            $ext = strtolower(pathinfo($value['name'] ?? '', PATHINFO_EXTENSION));
                        @endphp
                        @if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true))
                            <a href="{{ $fileUrl }}?inline=1" target="_blank" rel="noopener"><img src="{{ $fileUrl }}?inline=1" alt="{{ $value['name'] }}" style="max-width:100%;max-height:420px;border-radius:12px;border:1px solid var(--border)"></a>
                        @endif
                        <div style="margin-top:10px" class="flex items-center gap-3 wrap">
                            <strong>{{ $value['name'] }}</strong>
                            <small class="dim">{{ number_format(($value['size'] ?? 0) / 1024, 1) }} KB</small>
                            @if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'], true))
                                <a href="{{ $fileUrl }}?inline=1" target="_blank" rel="noopener" class="btn btn-sm"><x-icon name="eye" /> Open</a>
                            @endif
                            <a href="{{ $fileUrl }}" class="btn btn-sm"><x-icon name="arrow-right" /> Download</a>
                        </div>
                    @else
                        <span class="dim">—</span>
                    @endif
                @elseif ($f->type === 'textarea')
                    <div style="white-space:pre-wrap">{{ $f->display($value) ?: '—' }}</div>
                @else
                    <div>{{ $f->display($value) !== '' ? $f->display($value) : '—' }}</div>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
