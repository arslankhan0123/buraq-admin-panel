<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    @include('partials.theme-head')
    <title>Sign in · {{ \App\Support\CompanyProfile::name() }}</title>
</head>
<body>
<div class="ai-bg"></div>
<div class="auth-wrap">
    <div class="auth-side">
        <a href="{{ route('home') }}" class="brand" style="padding:0">
            @include('partials.brand-logo')
            <span class="brand-name">{{ \App\Support\CompanyProfile::name() }}</span>
        </a>
        <div>
            <h2>Welcome back to your <span class="gradient-text">AI-ready</span> control center.</h2>
            <p>Sign in to manage your companies, sites and team, and to follow live locations.</p>
            <div class="auth-points">
                <div><x-icon name="database" /> Companies and sites in one place</div>
                <div><x-icon name="shield" /> Role-based access for admins, managers and staff</div>
                <div><x-icon name="zap" /> Live location tracking from the mobile app</div>
            </div>
        </div>
        <small class="dim">© {{ date('Y') }} {{ \App\Support\CompanyProfile::name() }}</small>
    </div>

    <div class="auth-form">
        <div class="card auth-card glow-border">
            <h1>Sign in</h1>
            <p>Enter the email and password you received.</p>

            @include('partials.flash', ['hideErrorSummary' => true])

            <form method="POST" action="{{ route('login.attempt') }}" class="grid" style="gap:16px">
                @csrf
                <div class="field">
                    <label for="email">Email</label>
                    <div class="input-icon">
                        <x-icon name="mail" />
                        <input id="email" type="email" name="email" class="input" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="you@company.com">
                    </div>
                    @error('email')<span class="error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-icon">
                        <x-icon name="lock" />
                        <input id="password" type="password" name="password" class="input" required autocomplete="current-password" placeholder="••••••••">
                    </div>
                    @error('password')<span class="error">{{ $message }}</span>@enderror
                </div>
                <label class="checkbox"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in <x-icon name="arrow-right" /></button>
            </form>
            <p class="dim sm mt-3" style="text-align:center">No account? Accounts are created by your administrator.</p>
            <p class="sm mt-2" style="text-align:center"><a href="{{ route('home') }}" class="muted">← Back to home</a></p>
        </div>
    </div>
</div>
<script src="{{ asset('js/buraq.js') }}?v=4"></script>
</body>
</html>
