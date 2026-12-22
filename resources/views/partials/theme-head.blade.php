<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|jetbrains-mono:500,700&display=swap" rel="stylesheet">
@php $favicon = \App\Support\CompanyProfile::faviconUrl(); @endphp
@if ($favicon)
<link rel="icon" href="{{ $favicon }}">
@else
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='1'%3E%3Cstop stop-color='%230f766e'/%3E%3Cstop offset='1' stop-color='%2338bdf8'/%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='32' height='32' rx='9' fill='url(%23g)'/%3E%3Cpath d='M9 22 16 8l7 14-7-4z' fill='white'/%3E%3C/svg%3E">
@endif
<link rel="stylesheet" href="{{ asset('css/buraq.css') }}?v=10">
<script>
    (function () {
        var t = localStorage.getItem('buraq-theme');
        document.documentElement.setAttribute('data-theme', t === 'light' ? 'light' : 'dark');
    })();
</script>
