@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="card hero-banner glow-border">
    <div class="orb"></div>
    <div>
        <h2>Welcome, {{ strtok(auth()->user()->name, ' ') }} 👋</h2>
        <p>Manage your companies, sites and team from one place.</p>
    </div>
    <div class="flex gap-2 wrap">
        @can('companies.create')<a href="{{ route('admin.companies.create') }}" class="btn"><x-icon name="company" /> Add company</a>@endcan
        @can('sites.create')<a href="{{ route('admin.sites.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add site</a>@endcan
    </div>
</div>

<div class="grid grid-4">
    @foreach ([['users', 'Users', 'users', ''], ['companies', 'Companies', 'company', 'cyan'], ['sites', 'Sites', 'site', 'pink'], ['online', 'Online now', 'navigation', 'green']] as [$key, $label, $icon, $tone])
        <div class="card stat">
            <div class="stat-top"><span class="stat-label">{{ $label }}</span><span class="stat-icon {{ $tone }}"><x-icon :name="$icon" /></span></div>
            <div class="stat-value">{{ $stats[$key] }}</div>
        </div>
    @endforeach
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
            @can('users.view')<a href="{{ route('admin.users.index') }}" class="btn btn-sm">Manage</a>@endcan</div>
        <div class="list">
            @forelse ($recentUsers as $u)
                <div class="list-item">
                    <span class="avatar avatar-sm">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    <div class="grow"><strong>{{ $u->name }}</strong><small>{{ $u->email }}</small></div>
                    <span class="badge badge-violet no-dot">{{ $u->roleLabel() }}</span>
                </div>
            @empty
                <div class="empty" style="padding:30px"><p>No users yet.</p></div>
            @endforelse
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head"><div><h3>Recent sites</h3><p>Latest sites across all companies</p></div><a href="{{ route('admin.sites.index') }}" class="btn btn-sm">View all</a></div>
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
