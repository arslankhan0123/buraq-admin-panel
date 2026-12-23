@extends('layouts.app')
@section('title', $person->name.' · Employee profile')
@section('content')
@php
    $initials = collect(explode(' ', trim($person->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $pct = $profile->completion();
    $signedCount = $policies->filter(fn ($p) => $signed->has($p->id))->count();
    $taxDone = $templates->filter(fn ($t) => $submitted->has($t->id))->count();
@endphp
<div class="pf-hero">
    <span class="pf-avatar">{{ $initials }}</span>
    <div class="pf-who">
        <h1>{{ $person->name }}</h1>
        <div class="pf-chips">
            <span class="badge badge-violet no-dot">{{ $person->roleLabel() }}</span>
            <span class="badge {{ $person->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($person->status) }}</span>
            <span class="dim">{{ $person->email }}</span>
        </div>
    </div>
    <div class="pf-done"><small>Profile completion</small><strong>{{ $pct }}%</strong><div class="pf-bar"><i style="width:{{ $pct }}%"></i></div></div>
    <a href="{{ route('admin.users.index') }}" class="btn"><x-icon name="arrow-left" /> Back to users</a>
</div>

<div class="pf-cols">
    <div class="pf-col">
        <section class="card pf-card tone-blue" id="basic">
            <div class="pf-head"><x-icon name="user" /><h3>Basic info</h3></div>
            <div class="pf-body">
                <dl class="pf-dl">
                    <dt>System ID</dt><dd>#{{ $person->id }}</dd>
                    <dt>Email</dt><dd>{{ $person->email }}</dd>
                    <dt>Phone</dt><dd>{{ $person->phone ?: '—' }}</dd>
                    <dt>System role</dt><dd><span class="badge badge-violet no-dot">{{ $person->roleLabel() }}</span></dd>
                    <dt>Status</dt><dd><span class="badge {{ $person->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($person->status) }}</span></dd>
                </dl>
                @can('users.edit')<div class="pf-actions"><a href="{{ route('admin.users.edit', $person) }}" class="btn btn-sm"><x-icon name="edit" /> Edit user account</a></div>@endcan
            </div>
        </section>

        @include('admin.employees._section', ['key' => 'office', 'def' => $sections['office']])
        @include('admin.employees._section', ['key' => 'availability', 'def' => $sections['availability']])

        <section class="card pf-card tone-navy" id="payslips">
            <div class="pf-head"><x-icon name="wallet" /><h3>Pay slips</h3><span class="pf-count">{{ $paySlips->count() }} {{ \Illuminate\Support\Str::plural('file', $paySlips->count()) }}</span></div>
            <div class="pf-body">
                <form method="POST" action="{{ route('admin.users.profile.payslips.store', $person) }}" enctype="multipart/form-data" class="pf-inline">
                    @csrf
                    <select name="month" class="select">@foreach ($months as $n => $m)<option value="{{ $n }}" @selected(old('month', now()->month) == $n)>{{ $m }}</option>@endforeach</select>
                    <input name="year" type="number" class="input" value="{{ old('year', now()->year) }}" min="2000" max="2100" style="max-width:100px">
                    <input name="file" type="file" class="input" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                    <button class="btn btn-primary btn-sm"><x-icon name="upload" /> Upload</button>
                </form>
                @foreach (['month', 'year', 'file'] as $f)@error($f)<span class="error">{{ $message }}</span>@enderror @endforeach
                @forelse ($paySlips as $slip)
                    <div class="pf-row">
                        <div><strong>{{ $slip->periodLabel() }}</strong><small>Uploaded {{ $slip->created_at->format('j M Y') }}@if ($slip->original_name) · {{ $slip->original_name }}@endif</small></div>
                        <div class="actions">
                            <a href="{{ route('admin.users.profile.payslips.show', [$person, $slip]) }}" class="btn btn-sm btn-icon" title="Download"><x-icon name="download" /></a>
                            <form method="POST" action="{{ route('admin.users.profile.payslips.destroy', [$person, $slip]) }}" data-confirm="Delete the {{ $slip->periodLabel() }} pay slip?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                        </div>
                    </div>
                @empty
                    <p class="dim pf-empty">No pay slips yet.</p>
                @endforelse
            </div>
        </section>

        <section class="card pf-card tone-amber" id="policies">
            <div class="pf-head"><x-icon name="pdf" /><h3>Policies status</h3><span class="pf-count">{{ $signedCount }} / {{ $policies->count() }}</span></div>
            <div class="pf-body">
                @forelse ($policies as $policy)
                    @php $sig = $signed->get($policy->id); @endphp
                    <div class="pf-row">
                        <div><strong>{{ $policy->title }}</strong><small>{{ $sig ? 'Signed on '.$sig->signed_on->format('j M Y') : 'Not signed' }}</small></div>
                        <div class="actions">
                            <span class="badge {{ $sig ? 'badge-success' : 'badge-warning' }}">{{ $sig ? 'Signed' : 'Pending' }}</span>
                            @if ($sig)
                                <form method="POST" action="{{ route('admin.users.profile.policies.unsign', [$person, $policy]) }}">@csrf @method('DELETE')<button class="btn btn-sm" title="Mark as pending">Undo</button></form>
                            @else
                                <form method="POST" action="{{ route('admin.users.profile.policies.sign', [$person, $policy]) }}" class="pf-inline">@csrf<input type="date" name="signed_on" class="input" value="{{ now()->toDateString() }}" style="max-width:150px"><button class="btn btn-sm btn-primary">Mark signed</button></form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="dim pf-empty">No active policies. @can('settings.hr')<a href="{{ route('admin.settings.hr') }}">Add policies</a>@endcan</p>
                @endforelse
            </div>
        </section>

        <section class="card pf-card tone-red" id="tax">
            <div class="pf-head"><x-icon name="card" /><h3>Tax documents</h3><span class="pf-count">{{ $taxDone }} / {{ $templates->count() }}</span></div>
            <div class="pf-body">
                @forelse ($templates as $tpl)
                    @php $sub = $submitted->get($tpl->id); @endphp
                    <div class="pf-row pf-row-wrap">
                        <div><strong>{{ $tpl->type }}</strong><small>{{ $sub ? 'Received '.$sub->updated_at->format('j M Y') : 'Required' }}</small></div>
                        <div class="actions">
                            @if ($tpl->file_path)<a href="{{ route('admin.users.profile.tax.template', [$person, $tpl]) }}" class="btn btn-sm"><x-icon name="download" /> Template</a>@endif
                            @if ($sub)
                                <a href="{{ route('admin.users.profile.tax.show', [$person, $tpl]) }}" class="btn btn-sm"><x-icon name="download" /> Filled form</a>
                                <form method="POST" action="{{ route('admin.users.profile.tax.destroy', [$person, $tpl]) }}" data-confirm="Remove this document?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Remove"><x-icon name="trash" /></button></form>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('admin.users.profile.tax.store', [$person, $tpl]) }}" enctype="multipart/form-data" class="pf-inline pf-full">
                            @csrf
                            <input name="file" type="file" class="input" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                            <button class="btn btn-sm btn-primary"><x-icon name="upload" /> {{ $sub ? 'Replace' : 'Upload' }}</button>
                        </form>
                    </div>
                @empty
                    <p class="dim pf-empty">No tax documents set up. @can('settings.hr')<a href="{{ route('admin.settings.hr') }}">Add one</a>@endcan</p>
                @endforelse
                @error('file')<span class="error">{{ $message }}</span>@enderror
            </div>
        </section>
    </div>

    <div class="pf-col">
        @include('admin.employees._section', ['key' => 'personal', 'def' => $sections['personal']])
        @include('admin.employees._section', ['key' => 'emergency', 'def' => $sections['emergency']])
        @include('admin.employees._section', ['key' => 'licenses', 'def' => $sections['licenses']])
        @include('admin.employees._section', ['key' => 'banking', 'def' => $sections['banking']])
        @include('admin.employees._section', ['key' => 'offer', 'def' => $sections['offer']])
        @isset($sections['more'])
            @include('admin.employees._section', ['key' => 'more', 'def' => $sections['more']])
        @endisset

        <section class="card pf-card tone-violet" id="quiz">
            <div class="pf-head"><x-icon name="sparkles" /><h3>Orientation quiz attempts</h3><span class="pf-count">{{ $attempts->count() }}</span></div>
            <div class="pf-body">
                @forelse ($attempts as $a)
                    <div class="pf-row">
                        <div><strong>{{ $a->title }}</strong><small>{{ $a->attempted_at->format('j M Y, g:i A') }}@if ($a->notes) · {{ $a->notes }}@endif</small></div>
                        <div class="actions">
                            @if ($a->score !== null)<span class="badge badge-muted no-dot">Score: {{ $a->score }}%</span>@endif
                            <span class="badge {{ $a->passed ? 'badge-success' : 'badge-danger' }}">{{ $a->passed ? 'Passed' : 'Failed' }}</span>
                            <form method="POST" action="{{ route('admin.users.profile.attempts.destroy', [$person, $a]) }}" data-confirm="Delete this attempt?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                        </div>
                    </div>
                @empty
                    <p class="dim pf-empty">No attempts recorded yet.</p>
                @endforelse
                <form method="POST" action="{{ route('admin.users.profile.attempts.store', $person) }}" class="form-grid pf-add">
                    @csrf
                    <x-field name="title" id="at_title" label="Orientation / quiz name" :value="null" required span />
                    <x-field name="score" id="at_score" type="number" label="Score (%)" :value="null" min="0" max="100" />
                    <x-field name="result" id="at_result" label="Result" :options="['passed' => 'Passed', 'failed' => 'Failed']" :value="old('result', 'passed')" />
                    <x-field name="attempted_at" id="at_date" type="datetime-local" label="Date" :value="now()->format('Y-m-d\TH:i')" />
                    <x-field name="notes" id="at_notes" label="Notes" :value="null" />
                    <div class="pf-actions span-2"><button class="btn btn-primary btn-sm"><x-icon name="plus" /> Add attempt</button></div>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
