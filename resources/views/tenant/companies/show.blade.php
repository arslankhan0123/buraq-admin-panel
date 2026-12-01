@extends('layouts.app')
@section('title', $company->name)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('tenant.companies.index') }}">Companies</a> / <span>{{ $company->name }}</span></div>
        <div class="flex items-center gap-3">
            <span class="avatar avatar-lg">{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</span>
            <div><h1>{{ $company->name }}</h1><p>{{ collect([$company->city, $company->country])->filter()->implode(', ') ?: 'No location' }}</p></div>
        </div>
    </div>
    @if ($ctx->can('manage-records'))
    <div class="flex gap-2">
        <a href="{{ route('tenant.companies.edit', $company) }}" class="btn"><x-icon name="edit" /> Edit</a>
        <a href="{{ route('tenant.sites.create', ['company' => $company->id]) }}" class="btn btn-primary"><x-icon name="plus" /> Add site</a>
    </div>
    @endif
</div>
<div class="grid grid-main">
    <div class="card">
        <div class="card-head"><div><h3>Sites</h3><p>{{ $company->sites->count() }} site(s)</p></div></div>
        <div class="list">
            @forelse ($company->sites as $s)
                <div class="list-item">
                    <span class="stat-icon" style="width:34px;height:34px"><x-icon name="site" style="width:16px;height:16px" /></span>
                    <div class="grow"><strong>{{ $s->name }} @if ($s->code)<code class="dim">#{{ $s->code }}</code>@endif</strong><small>{{ $s->address ?: '—' }} {{ $s->city ? '· '.$s->city : '' }}</small></div>
                    <span class="badge {{ $s->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($s->status) }}</span>
                    @if ($ctx->can('manage-records'))<a href="{{ route('tenant.sites.edit', $s) }}" class="btn btn-sm btn-icon"><x-icon name="edit" /></a>@endif
                </div>
            @empty
                <div class="empty"><x-icon name="site" /><h4>No sites yet</h4></div>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h3>Details</h3></div>
        <div class="card-body">
            <dl class="kv" style="grid-template-columns:120px 1fr">
                <dt>Email</dt><dd>{{ $company->email ?: '—' }}</dd>
                <dt>Phone</dt><dd>{{ $company->phone ?: '—' }}</dd>
                <dt>Reg. no.</dt><dd>{{ $company->registration_no ?: '—' }}</dd>
                <dt>Address</dt><dd>{{ $company->address ?: '—' }}</dd>
                <dt>Status</dt><dd><span class="badge {{ $company->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($company->status) }}</span></dd>
                <dt>Added</dt><dd>{{ $company->created_at->format('d M Y') }}</dd>
            </dl>
        </div>
    </div>
</div>
@endsection
