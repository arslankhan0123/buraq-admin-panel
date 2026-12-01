@php
    $isAdmin = request()->routeIs('admin.*');
    if ($isAdmin) {
        $me = auth('web')->user();
        $displayName = $me->name;
        $displayRole = 'Master Admin';
        $nav = [
            ['section' => 'Overview'],
            ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard'],
            ['section' => 'Management'],
            ['route' => 'admin.tenants.index', 'match' => 'admin.tenants.*', 'icon' => 'tenants', 'label' => 'Tenants'],
            ['route' => 'admin.plans.index', 'match' => 'admin.plans.*', 'icon' => 'plans', 'label' => 'Subscription plans'],
            ['section' => 'Account'],
            ['route' => 'admin.profile', 'match' => 'admin.profile*', 'icon' => 'user', 'label' => 'My profile'],
        ];
        $profileRoute = route('admin.profile');
    } else {
        $displayName = $ctx->name();
        $displayRole = $ctx->roleLabel().' · '.$ctx->tenant->name;
        $nav = array_values(array_filter([
            ['section' => 'Overview'],
            ['route' => 'tenant.dashboard', 'match' => 'tenant.dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard'],
            ['section' => 'Workspace'],
            $ctx->can('manage-users') ? ['route' => 'tenant.users.index', 'match' => 'tenant.users.*', 'icon' => 'users', 'label' => 'Users'] : null,
            ['route' => 'tenant.companies.index', 'match' => 'tenant.companies.*', 'icon' => 'company', 'label' => 'Companies'],
            ['route' => 'tenant.sites.index', 'match' => 'tenant.sites.*', 'icon' => 'site', 'label' => 'Sites'],
            $ctx->can('view-locations') ? ['route' => 'tenant.locations.index', 'match' => 'tenant.locations.*', 'icon' => 'navigation', 'label' => 'Live locations'] : null,
            ['section' => 'Settings'],
            ['route' => 'tenant.settings.profile', 'match' => 'tenant.settings.profile*', 'icon' => 'user', 'label' => 'Profile & security'],
            $ctx->can('manage-settings') ? ['route' => 'tenant.settings.smtp', 'match' => 'tenant.settings.smtp*', 'icon' => 'mail', 'label' => 'Email (SMTP)'] : null,
            ['route' => 'tenant.subscription', 'match' => 'tenant.subscription', 'icon' => 'card', 'label' => 'Subscription'],
        ]));
        $profileRoute = route('tenant.settings.profile');
    }
    $initials = collect(explode(' ', trim($displayName)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.theme-head')
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
</head>
<body>
<div class="ai-bg"></div>
<div class="overlay"></div>
<div class="shell">
    <aside class="sidebar">
        <a href="{{ $isAdmin ? route('admin.dashboard') : route('tenant.dashboard') }}" class="brand">
            <span class="brand-logo"><x-icon name="logo" /></span>
            <span>
                <div class="brand-name">{{ config('app.name') }}</div>
                <div class="brand-sub">{{ $isAdmin ? 'Master control' : $ctx->tenant->name }}</div>
            </span>
        </a>

        <nav>
            @foreach ($nav as $item)
                @if (isset($item['section']))
                    <div class="nav-section">{{ $item['section'] }}</div>
                @else
                    <a href="{{ route($item['route']) }}" class="nav-link {{ request()->routeIs($item['match']) ? 'active' : '' }}">
                        <x-icon :name="$item['icon']" /> {{ $item['label'] }}
                    </a>
                @endif
            @endforeach
        </nav>

        <div class="sidebar-foot">
            @unless ($isAdmin)
                <div class="plan-card">
                    <div class="flex items-center justify-between">
                        <strong>{{ $ctx->tenant->plan?->name ?? 'No plan' }}</strong>
                        <x-icon name="sparkles" style="width:16px;height:16px;color:var(--accent)" />
                    </div>
                    <small>
                        @if ($ctx->tenant->subscription_ends_at)
                            {{ $ctx->tenant->subscriptionExpired() ? 'Expired' : 'Renews' }} {{ $ctx->tenant->subscription_ends_at->format('d M Y') }}
                        @else
                            No expiry
                        @endif
                    </small>
                </div>
            @endunless
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="nav-link btn-block" style="border:0;background:none;cursor:pointer;font:inherit;width:100%">
                    <x-icon name="logout" /> Sign out
                </button>
            </form>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="btn btn-icon btn-ghost menu-toggle" data-nav-toggle aria-label="Menu"><x-icon name="menu" /></button>
            <div class="search">
                @hasSection('search')
                    @yield('search')
                @else
                    <div class="input-icon"><x-icon name="search" /><input class="input" style="height:38px" placeholder="Search…" disabled></div>
                @endif
            </div>
            <div class="topbar-right">
                <button class="btn btn-icon btn-ghost" data-theme-toggle aria-label="Toggle theme" title="Toggle light / dark">
                    <x-icon name="sun" />
                </button>
                <div class="user-menu">
                    <button class="user-trigger" data-dropdown>
                        <span class="avatar avatar-sm">{{ $initials }}</span>
                        <span class="meta"><strong>{{ $displayName }}</strong><small>{{ $displayRole }}</small></span>
                    </button>
                    <div class="dropdown">
                        <a href="{{ $profileRoute }}"><x-icon name="user" /> Profile</a>
                        <hr>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><x-icon name="logout" /> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('js/buraq.js') }}?v=1"></script>
</body>
</html>
