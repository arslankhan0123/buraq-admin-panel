<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    @include('partials.theme-head')
    <title>{{ \App\Support\CompanyProfile::name() }} · company & site management</title>
    <meta name="description" content="{{ \App\Support\CompanyProfile::name() }} is an admin panel for managing companies, sites, your team and live locations.">
</head>
<body>
<div class="ai-bg"></div>

<header class="l-nav">
    <div class="l-container">
        <a href="{{ route('home') }}" class="brand" style="padding:0">
            @include('partials.brand-logo')
            <span class="brand-name">{{ \App\Support\CompanyProfile::name() }}</span>
        </a>
        <nav class="l-links">
            <a href="#features">Features</a>
            <a href="#how">How it works</a>
        </nav>
        <div class="right">
            <button class="btn btn-icon btn-ghost" data-theme-toggle aria-label="Toggle theme"><x-icon name="sun" /></button>
            <a href="{{ route('login') }}" class="btn btn-primary"><x-icon name="login" /> Admin Panel Login</a>
        </div>
    </div>
</header>

<section class="hero">
    <div class="l-container">
        <span class="pill"><b>NEW</b> Live location tracking</span>
        <h1>The <span class="gradient-text">intelligent</span> control center for your company</h1>
        <p class="lead">Manage your companies, sites and team, and see where your people are on a live map.</p>
        <div class="cta">
            <a href="{{ route('login') }}" class="btn btn-primary btn-lg"><x-icon name="login" /> Admin Panel Login</a>
            <a href="#features" class="btn btn-lg">Explore features <x-icon name="arrow-right" /></a>
        </div>

        <div class="hero-shot card glow-border">
            <div class="window">
                <div class="window-bar"><i></i><i></i><i></i></div>
                <div class="window-body">
                    <div class="window-side">
                        <span class="on"></span><span></span><span></span><span></span><span></span>
                    </div>
                    <div class="window-main">
                        <div class="tile"><i></i><b></b></div>
                        <div class="tile"><i></i><b style="width:50%"></b></div>
                        <div class="tile"><i></i><b style="width:60%"></b></div>
                        <div class="chart">
                            @foreach ([40, 65, 50, 80, 62, 95, 74, 100] as $h)
                                <span style="height: {{ $h }}%"></span>
                            @endforeach
                        </div>
                        <div class="side-list"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section" id="features">
    <div class="l-container">
        <div class="section-head">
            <div class="eyebrow">Features</div>
            <h2>Everything you need to run your operations</h2>
            <p>A clean, role-based panel for admins, managers and staff.</p>
        </div>
        <div class="grid grid-3">
            @foreach ([
                ['company', 'Companies & sites', 'Organise your companies and their sites in a clear structure.'],
                ['users', 'Teams & roles', 'Add users as admins, managers or staff with the right access.'],
                ['mail', 'Instant credentials', 'New users receive their login email and password automatically.'],
                ['navigation', 'Live locations', 'See where your team is right now on a live map, with each day\'s trail.'],
                ['zap', 'Mobile API', 'A token-based API for your mobile app: login, profile, companies, sites and location.'],
                ['shield', 'Secure by design', 'No public sign-up, rate-limited login, hashed passwords and encrypted SMTP secrets.'],
            ] as [$icon, $title, $text])
                <div class="card feature">
                    <div class="stat-icon {{ ['', 'cyan', 'pink', 'green'][$loop->index % 4] }}"><x-icon :name="$icon" /></div>
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="section" id="how" style="padding-top:20px">
    <div class="l-container">
        <div class="section-head">
            <div class="eyebrow">How it works</div>
            <h2>Up and running in three steps</h2>
        </div>
        <div class="grid grid-3 steps">
            <div class="card step"><h3>Add your data</h3><p>Create your companies and their sites.</p></div>
            <div class="card step"><h3>Invite your team</h3><p>Add users and their login details are emailed to them.</p></div>
            <div class="card step"><h3>Go live</h3><p>Users sign in from the mobile app and share their live location.</p></div>
        </div>
    </div>
</section>

<section class="section" style="padding-top:20px">
    <div class="l-container">
        <div class="card cta-band glow-border">
            <div class="orb" style="position:absolute;left:-80px;top:-120px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(139,92,246,.35),transparent 70%)"></div>
            <h2>Ready to get started?</h2>
            <p>Sign in to the admin panel to manage users, companies and sites.</p>
            <a href="{{ route('login') }}" class="btn btn-primary btn-lg"><x-icon name="login" /> Admin Panel Login</a>
        </div>
    </div>
</section>

<footer class="l-footer">
    <div class="l-container">
        <span>© {{ date('Y') }} {{ \App\Support\CompanyProfile::name() }}. All rights reserved.</span>
        <span>Built with Laravel {{ app()->version() }} · PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }}</span>
    </div>
</footer>
<script src="{{ asset('js/buraq.js') }}?v=4"></script>
</body>
</html>
