@php
    $signedIn = false;
    try { $signedIn = auth()->check(); } catch (\Throwable $e) {}
    $homeUrl = $signedIn ? route('admin.dashboard') : route('home');
    $homeLabel = $signedIn ? 'Back to dashboard' : 'Back to home';
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    @include('partials.theme-head')
    <title>@yield('code') · @yield('title') · {{ config('app.name') }}</title>
</head>
<body>
<div class="ai-bg"></div>
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px">
    <div class="card glow-border" style="width:100%;max-width:520px;padding:44px 36px;text-align:center;position:relative;overflow:hidden">
        <a href="{{ route('home') }}" class="brand" style="padding:0;justify-content:center;margin-bottom:26px">
            <span class="brand-logo"><x-icon name="logo" /></span>
            <span class="brand-name">{{ config('app.name') }}</span>
        </a>
        <div class="gradient-text" style="font-size:84px;font-weight:800;line-height:1;letter-spacing:-.03em">@yield('code')</div>
        <h1 style="font-size:22px;margin:14px 0 8px">@yield('title')</h1>
        <p class="muted" style="margin:0 auto 28px;max-width:380px">@yield('message')</p>
        <div class="flex gap-2 wrap" style="justify-content:center">
            <button type="button" class="btn" onclick="history.length > 1 ? history.back() : (location.href='{{ $homeUrl }}')"><x-icon name="arrow-left" /> Go back</button>
            <a href="{{ $homeUrl }}" class="btn btn-primary">{{ $homeLabel }}</a>
            @yield('extra')
        </div>
    </div>
</div>
<script src="{{ asset('js/buraq.js') }}?v=4"></script>
</body>
</html>
