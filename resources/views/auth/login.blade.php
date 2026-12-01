<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.theme-head')
    <title>Sign in · {{ config('app.name') }}</title>
</head>
<body>
<div class="ai-bg"></div>
<div class="auth-wrap">
    <div class="auth-side">
        <a href="{{ route('home') }}" class="brand" style="padding:0">
            <span class="brand-logo"><x-icon name="logo" /></span>
            <span class="brand-name">{{ config('app.name') }}</span>
        </a>
        <div>
            <h2>Welcome back to your <span class="gradient-text">AI-ready</span> control center.</h2>
            <p>One secure sign-in for master admins, tenant owners and their teams. You will land on the right dashboard automatically.</p>
            <div class="auth-points">
                <div><x-icon name="database" /> Every tenant runs on its own database</div>
                <div><x-icon name="shield" /> Role-based access for owners, admins, managers and staff</div>
                <div><x-icon name="zap" /> Subscription-aware limits, applied instantly</div>
            </div>
        </div>
        <small class="dim">© {{ date('Y') }} {{ config('app.name') }}</small>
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
<script src="{{ asset('js/buraq.js') }}?v=1"></script>
</body>
</html>
