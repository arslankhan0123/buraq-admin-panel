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
        $me->can('runsheets.view') ? ['route' => 'admin.runsheets.index', 'match' => 'admin.runsheets.*', 'icon' => 'calendar', 'label' => 'Runsheets'] : null,
        $me->can('crews.view') ? ['route' => 'admin.crews.index', 'match' => 'admin.crews.*', 'icon' => 'users', 'label' => 'Crews'] : null,
        $me->can('attendance.view') ? ['route' => 'admin.attendance.index', 'match' => 'admin.attendance.*', 'icon' => 'clock', 'label' => 'Attendance'] : null,
        $me->can('forms.view') ? ['route' => 'admin.forms.index', 'match' => 'admin.forms.*', 'icon' => 'layers', 'label' => 'Forms'] : null,
        $me->can('reports.view') ? ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'icon' => 'trend', 'label' => 'Reports'] : null,
        $me->can('locations.view') ? ['route' => 'admin.locations.index', 'match' => 'admin.locations.*', 'icon' => 'navigation', 'label' => 'Live locations'] : null,
    ]));
    $profileRoute = route('admin.settings.profile');
    $initials = collect(explode(' ', trim($displayName)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="light">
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
            @include('partials.brand-logo')
            <span>
                <div class="brand-name">{{ \App\Support\CompanyProfile::name() }}</div>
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
                <a href="{{ $profileRoute }}" class="btn btn-icon btn-ghost {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}" aria-label="Settings" title="Settings">
                    <x-icon name="settings" />
                </a>
                <button class="btn btn-icon btn-ghost" data-theme-toggle aria-label="Toggle theme" title="Toggle light / dark">
                    <x-icon name="sun" />
                </button>
                <form method="POST" action="{{ route('logout') }}" class="topbar-logout">
                    @csrf
                    <button type="submit" class="btn btn-icon btn-ghost" aria-label="Sign out" title="Sign out"><x-icon name="logout" /></button>
                </form>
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
<script src="{{ asset('js/buraq.js') }}?v=4"></script>
</body>
</html>
