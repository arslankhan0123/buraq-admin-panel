<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|jetbrains-mono:500,700&display=swap" rel="stylesheet">
<link rel="icon" href="{{ \App\Support\CompanyProfile::faviconUrl() }}">
<link rel="apple-touch-icon" href="{{ asset('brand/favicon-192.png') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/buraq.css') }}?v=36">
<script>
    (function () {
        var t = localStorage.getItem('buraq-theme-choice');
        document.documentElement.setAttribute('data-theme', t === 'dark' ? 'dark' : 'light');
    })();
</script>
