@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="card hero-banner glow-border">
    <div class="orb"></div>
    <div>
        <h2>Welcome, {{ strtok($ctx->name(), ' ') }} 👋</h2>
        <p>This is the <strong>{{ $tenant->name }}</strong> workspace. Your data is stored in its own private database.</p>
    </div>
    @if ($ctx->can('manage-records'))
        <div class="flex gap-2 wrap">
            <a href="{{ route('tenant.companies.create') }}" class="btn"><x-icon name="company" /> Add company</a>
            <a href="{{ route('tenant.sites.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add site</a>
        </div>
    @endif
</div>

@if ($tenant->daysLeft() !== null && $tenant->daysLeft() <= 7)
    <div class="alert alert-warning"><x-icon name="clock" /><span>Your subscription ends in {{ $tenant->daysLeft() }} day(s), on {{ $tenant->subscription_ends_at->format('d M Y') }}. Contact the administrator to renew.</span></div>
@endif

<div class="grid grid-4">
    @foreach (['users' => 'users', 'companies' => 'company', 'sites' => 'site'] as $key => $icon)
        @php $u = $usage[$key]; $pct = $u['limit'] === PHP_INT_MAX ? 0 : ($u['limit'] ? min(100, $u['used'] / $u['limit'] * 100) : 100); @endphp
        <div class="card stat">
            <div class="stat-top"><span class="stat-label">{{ $u['label'] }}</span><span class="stat-icon {{ ['', 'cyan', 'pink'][$loop->index] }}"><x-icon :name="$icon" /></span></div>
            <div class="stat-value">{{ $u['used'] }} <small class="dim" style="font-size:15px;font-weight:600">/ {{ $u['limit'] === PHP_INT_MAX ? '∞' : $u['limit'] }}</small></div>
            <div class="progress mt-2 {{ $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : '') }}"><span style="width: {{ $pct }}%"></span></div>
        </div>
    @endforeach
    <div class="card stat">
        <div class="stat-top"><span class="stat-label">Subscription</span><span class="stat-icon green"><x-icon name="card" /></span></div>
        <div class="stat-value" style="font-size:24px">{{ $tenant->plan?->name ?? '—' }}</div>
        <div class="stat-foot">{{ $tenant->subscription_ends_at ? $tenant->daysLeft().' days left' : 'No expiry' }}</div>
    </div>
</div>

<div class="grid grid-main mt-3">
    <div class="card">
        <div class="card-head"><div><h3>Sites per company</h3><p>Your largest companies</p></div><x-icon name="trend" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body">
            @if ($sitesByCompany->isEmpty())
                <div class="empty" style="padding:30px"><x-icon name="company" /><h4>No companies yet</h4><p>Add a company to see insights here.</p></div>
            @else
                @php $max = max(1, $sitesByCompany->max('sites_count')); @endphp
                <div class="bars">
                    @foreach ($sitesByCompany as $c)
                        <div class="bar">
                            <div class="bar-fill" style="height: {{ max(4, $c->sites_count / $max * 100) }}%"><em>{{ $c->sites_count }}</em></div>
                            <small title="{{ $c->name }}">{{ \Illuminate\Support\Str::limit($c->name, 10) }}</small>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
    <div class="card">
        <div class="card-head"><div><h3>Team</h3><p>Recently added users</p></div>
            @if ($ctx->can('manage-users'))<a href="{{ route('tenant.users.index') }}" class="btn btn-sm">Manage</a>@endif</div>
        <div class="list">
            @forelse ($recentUsers as $u)
                <div class="list-item">
                    <span class="avatar avatar-sm">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    <div class="grow"><strong>{{ $u->name }}</strong><small>{{ $u->email }}</small></div>
                    <span class="badge badge-violet no-dot">{{ \App\Models\TenantScoped\TenantUser::ROLES[$u->role] ?? $u->role }}</span>
                </div>
            @empty
                <div class="empty" style="padding:30px"><p>No users yet.</p></div>
            @endforelse
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head"><div><h3>Recent sites</h3><p>Latest sites across all companies</p></div><a href="{{ route('tenant.sites.index') }}" class="btn btn-sm">View all</a></div>
    <div class="list">
        @forelse ($recentSites as $s)
            <div class="list-item">
                <span class="stat-icon" style="width:34px;height:34px"><x-icon name="site" style="width:16px;height:16px" /></span>
                <div class="grow"><strong>{{ $s->name }}</strong><small>{{ $s->company?->name }} · {{ $s->city ?: 'No city' }}</small></div>
                <span class="badge {{ $s->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($s->status) }}</span>
            </div>
        @empty
            <div class="empty" style="padding:30px"><p>No sites yet.</p></div>
        @endforelse
    </div>
</div>
@endsection
