@php
    $me = auth()->user();
    $displayName = $me->name;
    $displayRole = $me->roleLabel();
    $nav = array_values(array_filter([
        ['section' => 'Overview'],
        ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard'],
        ['section' => 'Workspace'],
        $me->can('users.view') ? ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'icon' => 'users', 'label' => 'Users'] : null,
        $me->can('roles.view') ? ['route' => 'admin.roles.index', 'match' => 'admin.roles.*', 'icon' => 'shield', 'label' => 'Roles'] : null,
        $me->can('companies.view') ? ['route' => 'admin.companies.index', 'match' => 'admin.companies.*', 'icon' => 'company', 'label' => 'Companies'] : null,
        $me->can('sites.view') ? ['route' => 'admin.sites.index', 'match' => 'admin.sites.*', 'icon' => 'site', 'label' => 'Sites'] : null,
        $me->can('forms.view') ? ['route' => 'admin.forms.index', 'match' => 'admin.forms.*', 'icon' => 'layers', 'label' => 'Forms'] : null,
        $me->can('reports.view') ? ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'icon' => 'trend', 'label' => 'Reports'] : null,
        $me->can('locations.view') ? ['route' => 'admin.locations.index', 'match' => 'admin.locations.*', 'icon' => 'navigation', 'label' => 'Live locations'] : null,
        ['section' => 'Settings'],
        ['route' => 'admin.settings.profile', 'match' => 'admin.settings.profile*', 'icon' => 'user', 'label' => 'Profile & security'],
        $me->can('settings.smtp') ? ['route' => 'admin.settings.smtp', 'match' => 'admin.settings.smtp*', 'icon' => 'mail', 'label' => 'Email (SMTP)'] : null,
    ]));
    $profileRoute = route('admin.settings.profile');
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
        <a href="{{ route('admin.dashboard') }}" class="brand">
            <span class="brand-logo"><x-icon name="logo" /></span>
            <span>
                <div class="brand-name">{{ config('app.name') }}</div>
                <div class="brand-sub">Admin panel</div>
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
