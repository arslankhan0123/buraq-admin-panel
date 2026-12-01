@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="card hero-banner glow-border">
    <div class="orb"></div>
    <div>
        <h2>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ strtok(auth()->user()->name, ' ') }} 👋</h2>
        <p>Here is what is happening across your tenants today. Create a tenant and its database is provisioned automatically.</p>
    </div>
    <a href="{{ route('admin.tenants.create') }}" class="btn btn-primary"><x-icon name="plus" /> New tenant</a>
</div>

<div class="grid grid-4">
    <div class="card stat">
        <div class="stat-top"><span class="stat-label">Total tenants</span><span class="stat-icon"><x-icon name="tenants" /></span></div>
        <div class="stat-value">{{ $stats['tenants'] }}</div>
        <div class="stat-foot">All workspaces on the platform</div>
    </div>
    <div class="card stat">
        <div class="stat-top"><span class="stat-label">Active subscriptions</span><span class="stat-icon green"><x-icon name="shield" /></span></div>
        <div class="stat-value">{{ $stats['active'] }}</div>
        <div class="stat-foot">{{ $stats['tenants'] - $stats['active'] }} inactive or expired</div>
    </div>
    <div class="card stat">
        <div class="stat-top"><span class="stat-label">Expiring in 7 days</span><span class="stat-icon pink"><x-icon name="clock" /></span></div>
        <div class="stat-value">{{ $stats['expiring'] }}</div>
        <div class="stat-foot">Renew before they lose access</div>
    </div>
    <div class="card stat">
        <div class="stat-top"><span class="stat-label">Monthly revenue</span><span class="stat-icon cyan"><x-icon name="wallet" /></span></div>
        <div class="stat-value">${{ number_format($stats['mrr'], 0) }}</div>
        <div class="stat-foot">From active subscriptions</div>
    </div>
</div>

<div class="grid grid-main mt-3">
    <div class="card">
        <div class="card-head"><div><h3>Tenant growth</h3><p>New tenants in the last 6 months</p></div><x-icon name="trend" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body">
            @php $max = max(1, $growth->max('count')); @endphp
            <div class="bars">
                @foreach ($growth as $g)
                    <div class="bar">
                        <div class="bar-fill" style="height: {{ max(4, $g['count'] / $max * 100) }}%"><em>{{ $g['count'] }}</em></div>
                        <small>{{ $g['label'] }}</small>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-head"><div><h3>Plans</h3><p>Tenants per plan</p></div><a href="{{ route('admin.plans.index') }}" class="btn btn-sm">Manage</a></div>
        <div class="card-body grid" style="gap:18px">
            @php $total = max(1, $plans->sum('tenants_count')); @endphp
            @forelse ($plans as $plan)
                <div>
                    <div class="usage-row"><strong>{{ $plan->name }}</strong><span>{{ $plan->tenants_count }} tenants</span></div>
                    <div class="progress"><span style="width: {{ $plan->tenants_count / $total * 100 }}%"></span></div>
                </div>
            @empty
                <p class="muted">No plans yet.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head"><div><h3>Recent tenants</h3><p>Latest workspaces created</p></div><a href="{{ route('admin.tenants.index') }}" class="btn btn-sm">View all</a></div>
    @include('admin.tenants._table', ['tenants' => $recent, 'compact' => true])
</div>
@endsection
