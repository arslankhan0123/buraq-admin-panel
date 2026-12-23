@extends('layouts.app')
@php
    $module = $item->module();
    $noun = $item->isReport() ? 'report' : 'form';
    $by = $submission->user;
    $initials = $by ? collect(explode(' ', trim($by->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') : '?';
    // The approver's inputs are shown once the decision is taken.
    $shownFields = $submission->reviewed_at ? $item->userFields()->concat($item->approverFields()) : $item->userFields();
    $answered = $shownFields->filter(function ($f) use ($submission) {
        $v = $submission->data[$f->key] ?? null;
        return $f->type === 'checkbox' ? true : ! ($v === null || $v === '' || $v === [] || ($f->type === 'file' && ! \App\Models\DynamicField::filesOf($v)));
    })->count();
    $totalFields = $shownFields->count();
    $imageExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
@endphp
@section('title', $item->name.' · Answer #'.$submission->id)
@section('content')
@include('admin.builder._answer-styles')

<div class="breadcrumb" style="margin-bottom:10px"><a href="{{ route('admin.'.$module.'.index') }}">{{ ucfirst($module) }}</a> / @can($module.'.fill')<a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a>@else<span>{{ $item->name }}</span>@endcan / <a href="{{ route('admin.'.$module.'.submissions', $item) }}">Answers</a> / <span>#{{ $submission->id }}</span></div>

<div class="card ans-hero">
    <span class="ans-avatar">{{ $initials }}</span>
    <div style="min-width:0">
        <h1>{{ $item->name }}</h1>
        <div class="ans-meta">
            <span>Answer #{{ $submission->id }}</span>
            @if ($item->needs_approval)@include('admin.builder._status', ['s' => $submission])@endif
            <span>by <strong style="color:var(--text)">{{ $by?->name ?? 'Unknown user' }}</strong></span>
            <span title="{{ $submission->created_at->format('d M Y H:i:s') }}">{{ $submission->created_at->format('d M Y, H:i') }} · {{ $submission->created_at->diffForHumans() }}</span>
        </div>
    </div>
    <div class="ans-actions">
        <a href="{{ route('admin.'.$module.'.submissions', $item) }}" class="btn"><x-icon name="arrow-left" /> All answers</a>
        <a href="{{ route('admin.'.$module.'.submissions.pdf.one', [$item, $submission]) }}" class="btn btn-primary"><x-icon name="pdf" /> Download PDF</a>
        <button type="button" class="btn" onclick="window.print()">Print</button>
        @can($module.'.delete')
        <form method="POST" action="{{ route('admin.'.$module.'.submissions.destroy', [$item, $submission]) }}" data-confirm="Delete this answer?">
            @csrf @method('DELETE') <button class="btn btn-danger"><x-icon name="trash" /> Delete</button>
        </form>
        @endcan
    </div>
</div>

<div class="ans-layout">
    <div style="min-width:0">
    @if ($item->needs_approval)@include('admin.builder._review')@endif
    <div class="card">
        <div class="ans-fields">
            @foreach ($shownFields as $f)
                @php
                    $value = $submission->data[$f->key] ?? null;
                    $blank = $value === null || $value === '' || $value === [] || ($f->type === 'file' && ! \App\Models\DynamicField::filesOf($value));
                    $wide = in_array($f->type, ['textarea', 'file', 'multiselect', 'group'], true);
                @endphp
                <div class="ans-field {{ $wide ? 'wide' : '' }}">
                    <div class="ans-label"><span>{{ $f->label }}@if ($f->required) <span class="req">*</span>@endif</span>@if ($item->needs_approval && $f->isForApprover())<span class="badge badge-info no-dot">Approver</span>@endif</div>

                    @if ($f->type === 'checkbox')
                        <span class="badge {{ $value ? 'badge-success' : 'badge-muted' }}">{{ $value ? 'Yes' : 'No' }}</span>

                    @elseif ($blank)
                        <span class="ans-empty">Not answered</span>

                    @elseif ($f->type === 'group')
                        @php $entryCols = $f->columnList(); @endphp
                        <div class="dim" style="margin-bottom:8px;font-size:13px">{{ count($value) }} {{ \Illuminate\Support\Str::plural('entry', count($value)) }}</div>
                        <div class="ans-entries-wrap">
                            <table class="ans-entries">
                                <thead><tr><th>#</th>@foreach ($entryCols as $c)<th>{{ $c['label'] }}</th>@endforeach</tr></thead>
                                <tbody>
                                @foreach ($value as $n => $entry)
                                    <tr>
                                        <td class="no" data-label="#">{{ $n + 1 }}</td>
                                        @foreach ($entryCols as $c)
                                            @php $text = $f->cellText($c, $entry[$c['key']] ?? null); @endphp
                                            <td data-label="{{ $c['label'] }}">@if ($text === '')<span class="dim">—</span>@else{!! nl2br(e($text)) !!}@endif</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                    @elseif ($f->type === 'file')
                        @php $files = \App\Models\DynamicField::filesOf($value); @endphp
                        @if (count($files) > 1)<div class="dim" style="margin-bottom:8px;font-size:13px">{{ count($files) }} files</div>@endif
                        @foreach ($files as $n => $file)
                            @php
                                $fileUrl = route('admin.'.$module.'.submissions.file', [$item, $submission, $f->key]).($n ? '?i='.$n : '');
                                $inlineUrl = $fileUrl.($n ? '&' : '?').'inline=1';
                                $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                                $isImage = in_array($ext, $imageExt, true);
                            @endphp
                            <div class="ans-file" @if ($n) style="margin-top:12px" @endif>
                                @if ($isImage)
                                    <a class="ans-thumb" href="{{ $inlineUrl }}" target="_blank" rel="noopener" title="Open full size"><img src="{{ $inlineUrl }}" alt="{{ $file['name'] ?? '' }}" loading="lazy"></a>
                                @endif
                                <div class="ans-filebar">
                                    <span class="ans-ext">{{ $ext ?: 'file' }}</span>
                                    <div style="min-width:0">
                                        <div class="ans-filename">{{ $file['name'] ?? basename($file['path']) }}</div>
                                        <small class="dim">{{ number_format(($file['size'] ?? 0) / 1024, 1) }} KB</small>
                                    </div>
                                    <div class="btns">
                                        @if ($isImage || $ext === 'pdf')<a href="{{ $inlineUrl }}" target="_blank" rel="noopener" class="btn btn-sm"><x-icon name="eye" /> Open</a>@endif
                                        <a href="{{ $fileUrl }}" class="btn btn-sm"><x-icon name="arrow-right" /> Download</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                    @elseif ($f->type === 'multiselect')
                        <div class="ans-pills">
                            @foreach ((array) $value as $v)<span class="ans-pill">{{ $f->display([$v]) }}</span>@endforeach
                        </div>

                    @elseif ($f->type === 'select')
                        <span class="ans-pill">{{ $f->display($value) }}</span>

                    @elseif ($f->type === 'textarea')
                        <div class="ans-value text-box">{{ $value }}</div>

                    @elseif ($f->type === 'email')
                        <a class="ans-value" href="mailto:{{ $value }}">{{ $value }}</a>

                    @elseif ($f->type === 'number')
                        <span class="ans-num">{{ $value }}</span>

                    @elseif ($f->type === 'date')
                        @php try { $shown = \Illuminate\Support\Carbon::parse($value)->format('d M Y'); } catch (\Throwable $e) { $shown = $value; } @endphp
                        <div class="ans-value">{{ $shown }}</div>

                    @else
                        <div class="ans-value">{{ $value }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    </div>

    <aside class="ans-side">
        <div class="card">
            <dl class="ans-kv" style="margin:0">
                <div><dt>Submitted by</dt><dd><strong>{{ $by?->name ?? 'Unknown user' }}</strong>@if ($by?->email)<br><small class="dim">{{ $by->email }}</small>@endif</dd></div>
                <div><dt>Date</dt><dd>{{ $submission->created_at->format('d M Y, H:i') }}<br><small class="dim">{{ $submission->created_at->diffForHumans() }}</small></dd></div>
                <div><dt>{{ ucfirst($noun) }}</dt><dd>@can($module.'.fill')<a href="{{ route('admin.'.$module.'.show', $item) }}">{{ $item->name }}</a>@else{{ $item->name }}@endcan</dd></div>
                <div>
                    <dt>Completed</dt>
                    <dd>{{ $answered }} of {{ $totalFields }} {{ \Illuminate\Support\Str::plural('field', $totalFields) }}
                        <div class="ans-bar" style="margin-top:8px"><span style="width:{{ $totalFields ? round($answered / $totalFields * 100) : 0 }}%"></span></div></dd>
                </div>
            </dl>
            <div class="ans-nav">
                <a class="btn" @if ($newerId) href="{{ route('admin.'.$module.'.submissions.show', [$item, $newerId]) }}" @else aria-disabled="true" @endif><x-icon name="arrow-left" /> Newer</a>
                <a class="btn" @if ($olderId) href="{{ route('admin.'.$module.'.submissions.show', [$item, $olderId]) }}" @else aria-disabled="true" @endif>Older <x-icon name="arrow-right" /></a>
            </div>
        </div>
    </aside>
</div>
@endsection
