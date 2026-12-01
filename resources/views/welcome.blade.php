<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.theme-head')
    <title>{{ config('app.name') }} · AI-powered multi-tenant workspace</title>
    <meta name="description" content="{{ config('app.name') }} is a multi-tenant admin platform: every tenant gets its own secure database, team, companies and sites.">
</head>
<body>
<div class="ai-bg"></div>

<header class="l-nav">
    <div class="l-container">
        <a href="{{ route('home') }}" class="brand" style="padding:0">
            <span class="brand-logo"><x-icon name="logo" /></span>
            <span class="brand-name">{{ config('app.name') }}</span>
        </a>
        <nav class="l-links">
            <a href="#features">Features</a>
            <a href="#how">How it works</a>
            <a href="#pricing">Pricing</a>
        </nav>
        <div class="right">
            <button class="btn btn-icon btn-ghost" data-theme-toggle aria-label="Toggle theme"><x-icon name="sun" /></button>
            <a href="{{ route('login') }}" class="btn btn-primary"><x-icon name="login" /> Admin Panel Login</a>
        </div>
    </div>
</header>

<section class="hero">
    <div class="l-container">
        <span class="pill"><b>NEW</b> Isolated databases for every tenant</span>
        <h1>The <span class="gradient-text">intelligent</span> control center for your multi-tenant business</h1>
        <p class="lead">Launch tenants in seconds, manage subscriptions, and give every customer a secure workspace with their own users, companies and sites.</p>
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
            <h2>Everything you need to run tenants at scale</h2>
            <p>A clean, role-based panel for platform owners and their customers.</p>
        </div>
        <div class="grid grid-3">
            @foreach ([
                ['database', 'Database per tenant', 'Each tenant gets its own database, created and migrated automatically. Data never mixes.'],
                ['card', 'Subscriptions & plans', 'Plans control limits for users, companies and sites, plus features like custom SMTP.'],
                ['mail', 'Instant credentials', 'Tenants receive their login email and password automatically on create or update.'],
                ['users', 'Teams & roles', 'Tenants invite their own users as admins, managers or staff with the right access.'],
                ['company', 'Companies & sites', 'Organise each customer\'s companies and their sites in a clear structure.'],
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
            <h2>From new tenant to live workspace in three steps</h2>
        </div>
        <div class="grid grid-3 steps">
            <div class="card step"><h3>Create a tenant</h3><p>The master admin adds a tenant and picks a subscription plan.</p></div>
            <div class="card step"><h3>Database is provisioned</h3><p>A dedicated database is created and the login details are emailed.</p></div>
            <div class="card step"><h3>Tenant takes over</h3><p>The tenant signs in, adds users, companies, sites and their own SMTP.</p></div>
        </div>
    </div>
</section>

@if ($plans->isNotEmpty())
<section class="section" id="pricing" style="padding-top:20px">
    <div class="l-container">
        <div class="section-head">
            <div class="eyebrow">Pricing</div>
            <h2>Simple plans that grow with you</h2>
        </div>
        <div class="grid grid-3">
            @foreach ($plans as $plan)
                <div class="card card-pad {{ $loop->index === 1 ? 'glow-border' : '' }}">
                    <div class="flex items-center justify-between">
                        <h3>{{ $plan->name }}</h3>
                        @if ($loop->index === 1)<span class="badge badge-violet no-dot">Popular</span>@endif
                    </div>
                    <p class="muted mt-1 sm">{{ $plan->description }}</p>
                    <div class="price mt-3">${{ number_format($plan->price, 0) }} <small>/ {{ $plan->billing_cycle === 'yearly' ? 'year' : 'month' }}</small></div>
                    <ul class="feature-list">
                        <li><x-icon name="check" /> {{ $plan->max_users }} users</li>
                        <li><x-icon name="check" /> {{ $plan->max_companies }} companies</li>
                        <li><x-icon name="check" /> {{ $plan->max_sites }} sites</li>
                        @foreach (\App\Models\Plan::FEATURES as $key => $label)
                            <li class="{{ $plan->hasFeature($key) ? '' : 'off' }}"><x-icon name="check" /> {{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

<section class="section" style="padding-top:20px">
    <div class="l-container">
        <div class="card cta-band glow-border">
            <div class="orb" style="position:absolute;left:-80px;top:-120px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(139,92,246,.35),transparent 70%)"></div>
            <h2>Ready to manage your workspace?</h2>
            <p>Sign in to the admin panel to manage tenants, subscriptions, users, companies and sites.</p>
            <a href="{{ route('login') }}" class="btn btn-primary btn-lg"><x-icon name="login" /> Admin Panel Login</a>
        </div>
    </div>
</section>

<footer class="l-footer">
    <div class="l-container">
        <span>© {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</span>
        <span>Built with Laravel {{ app()->version() }} · PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }}</span>
    </div>
</footer>
<script src="{{ asset('js/buraq.js') }}?v=1"></script>
</body>
</html>
