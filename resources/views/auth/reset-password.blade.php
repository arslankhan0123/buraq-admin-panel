<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    @include('partials.theme-head')
    <title>New password · {{ \App\Support\CompanyProfile::name() }}</title>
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
            <h2>One step to your new password.</h2>
            <p>After you save it, every phone that uses the app has to sign in again.</p>
        </div>
        <small class="dim">© {{ date('Y') }} {{ \App\Support\CompanyProfile::name() }}</small>
    </div>

    <div class="auth-form">
        <div class="card auth-card glow-border">
            @if (session('done'))
                <h1>Password changed</h1>
                <p>Sign in with your new password in the mobile app. If you use the admin panel, sign in there with the same one.</p>
                <a href="{{ route('login') }}" class="btn btn-primary btn-lg btn-block">Admin panel sign in <x-icon name="arrow-right" /></a>
            @else
            <h1>Choose a new password</h1>
            <p>For {{ old('email', $email) }}</p>

            @include('partials.flash', ['hideErrorSummary' => true])
            @error('email')<div class="alert alert-error" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror

            <form method="POST" action="{{ route('password.update') }}" class="grid" style="gap:16px">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="email" value="{{ old('email', $email) }}">
                <div class="field">
                    <label for="password">New password</label>
                    <div class="input-icon"><x-icon name="lock" /><input id="password" type="password" name="password" class="input" required autofocus minlength="8" autocomplete="new-password"></div>
                    <span class="hint">At least 8 characters.</span>
                    @error('password')<span class="error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="password_confirmation">Repeat the password</label>
                    <div class="input-icon"><x-icon name="lock" /><input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password"></div>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Save password <x-icon name="arrow-right" /></button>
            </form>
            @endif
        </div>
    </div>
</div>
<script src="{{ asset('js/buraq.js') }}?v=4"></script>
</body>
</html>
