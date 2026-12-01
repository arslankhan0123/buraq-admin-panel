@extends('layouts.app')
@section('title', $tenant->name)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.tenants.index') }}">Tenants</a> / <span>{{ $tenant->name }}</span></div>
        <div class="flex items-center gap-3">
            <span class="avatar avatar-lg">{{ mb_strtoupper(mb_substr($tenant->name, 0, 2)) }}</span>
            <div>
                <h1>{{ $tenant->name }}</h1>
                <p class="flex items-center gap-2">@include('admin.tenants._status') <span>{{ $tenant->owner_name }} · {{ $tenant->email }}</span></p>
            </div>
        </div>
    </div>
    <div class="flex gap-2 wrap">
        <form method="POST" action="{{ route('admin.tenants.resend', $tenant) }}" data-confirm="Generate a new password and email it to {{ $tenant->email }}?">
            @csrf <button class="btn"><x-icon name="send" /> Resend login details</button>
        </form>
        <form method="POST" action="{{ route('admin.tenants.toggle', $tenant) }}">
            @csrf <button class="btn {{ $tenant->isSuspended() ? '' : 'btn-danger' }}"><x-icon name="power" /> {{ $tenant->isSuspended() ? 'Activate' : 'Suspend' }}</button>
        </form>
        <a href="{{ route('admin.tenants.edit', $tenant) }}" class="btn btn-primary"><x-icon name="edit" /> Edit</a>
    </div>
</div>

<div class="grid grid-3">
    @foreach (['users' => 'users', 'companies' => 'company', 'sites' => 'site'] as $key => $icon)
        @php $limit = $tenant->limit($key); $used = $usage[$key]; $pct = $limit === PHP_INT_MAX ? 0 : ($limit ? min(100, ($used ?? 0) / $limit * 100) : 100); @endphp
        <div class="card stat">
            <div class="stat-top"><span class="stat-label">{{ ucfirst($key) }}</span><span class="stat-icon"><x-icon :name="$icon" /></span></div>
            <div class="stat-value">{{ $used ?? '—' }} <small class="dim" style="font-size:15px;font-weight:600">/ {{ $limit === PHP_INT_MAX ? '∞' : $limit }}</small></div>
            <div class="progress mt-2 {{ $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : '') }}"><span style="width: {{ $pct }}%"></span></div>
        </div>
    @endforeach
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-head"><h3>Account</h3></div>
        <div class="card-body">
            <dl class="kv">
                <dt>Organisation</dt><dd>{{ $tenant->name }}</dd>
                <dt>Owner</dt><dd>{{ $tenant->owner_name }}</dd>
                <dt>Login email</dt><dd>{{ $tenant->email }}</dd>
                <dt>Phone</dt><dd>{{ $tenant->phone ?: '—' }}</dd>
                <dt>Workspace ID</dt><dd><code>{{ $tenant->slug }}</code></dd>
                <dt>Database</dt><dd><code>{{ $tenant->database }}</code></dd>
                <dt>Last login</dt><dd>{{ $tenant->last_login_at?->diffForHumans() ?? 'Never' }}</dd>
                <dt>Created</dt><dd>{{ $tenant->created_at->format('d M Y, H:i') }}</dd>
            </dl>
        </div>
    </div>
    <div class="card">
        <div class="card-head">
            <h3>Subscription</h3>
            <form method="POST" action="{{ route('admin.tenants.renew', $tenant) }}">
                @csrf <button class="btn btn-sm"><x-icon name="refresh" /> Renew {{ $tenant->plan?->duration_days ?? 30 }} days</button>
            </form>
        </div>
        <div class="card-body">
            <dl class="kv">
                <dt>Plan</dt><dd>{{ $tenant->plan?->name ?? '—' }}</dd>
                <dt>Price</dt><dd>@if ($tenant->plan) ${{ number_format($tenant->plan->price, 2) }} / {{ $tenant->plan->billing_cycle }} @else — @endif</dd>
                <dt>Started</dt><dd>{{ $tenant->subscription_starts_at?->format('d M Y') ?? '—' }}</dd>
                <dt>Ends</dt><dd>{{ $tenant->subscription_ends_at?->format('d M Y') ?? 'No expiry' }}
                    @if ($tenant->subscription_ends_at) <span class="dim">({{ $tenant->subscription_ends_at->diffForHumans() }})</span> @endif</dd>
                <dt>Features</dt>
                <dd class="flex wrap gap-2">
                    @forelse ($tenant->plan?->features ?? [] as $f)
                        <span class="badge badge-info no-dot">{{ \App\Models\Plan::FEATURES[$f] ?? $f }}</span>
                    @empty
                        <span class="dim">None</span>
                    @endforelse
                </dd>
            </dl>
        </div>
    </div>
</div>

<div class="card mt-3" style="border-color: rgba(248,113,113,.3)">
    <div class="card-head">
        <div><h3>Danger zone</h3><p>Deleting removes the tenant and drops its database.</p></div>
        <form method="POST" action="{{ route('admin.tenants.destroy', $tenant) }}" data-confirm="Delete {{ $tenant->name }} and its entire database? This cannot be undone.">
            @csrf @method('DELETE') <button class="btn btn-danger"><x-icon name="trash" /> Delete tenant</button>
        </form>
    </div>
</div>
@endsection
