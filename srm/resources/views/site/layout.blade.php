<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', "BiligAI — ta'lim platformasi: o'quv markazlari, o'quvchilar va o'qituvchilar uchun")</title>
    <meta name="description" content="@yield('desc', "O'quv markazini boshqarish, QR davomat, telefon fokus rejimi, onlayn imtihon va ochiq kurslar katalogi.")">
    <meta name="color-scheme" content="light dark">
    <meta property="og:title" content="BiligAI">
    <meta property="og:description" content="Ta'lim ekotizimi: o'quv markazlari, o'quvchilar, o'qituvchilar va ota-onalar uchun.">
    <meta property="og:image" content="{{ url('/assets/og.png') }}">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/site.css?v={{ @filemtime(public_path('assets/site.css')) ?: 1 }}">
</head>
<body>
@php
    $menu = [
        '/imkoniyatlar' => 'Imkoniyatlar', '/markazlar' => 'Markazlarga', '/oquvchilar' => "O'quvchilarga",
        '/oqituvchilar' => "O'qituvchilarga", '/ota-onalar' => 'Ota-onalarga', '/kurslar' => 'Kurslar', '/yangiliklar' => 'Yangiliklar', '/tariflar' => 'Tariflar',
    ];
    $here = '/'.request()->segment(1);
@endphp
<header class="nav">
    <div class="wrap">
        <a class="logo" href="/" aria-label="BiligAI — bosh sahifa">
            <img src="/assets/logo.svg" width="28" height="28" alt="">
            Bilig<b>AI</b>
        </a>
        <nav class="nav-links" aria-label="Asosiy">
            @foreach ($menu as $href => $label)<a class="t {{ $here === $href ? 'on' : '' }}" href="{{ $href }}">{{ $label }}</a>@endforeach
        </nav>
        <div class="nav-end">
            <button type="button" class="tt" data-theme-toggle title="Mavzu" aria-label="Mavzuni almashtirish">
                <span data-ico="light"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M6.3 17.7l-1.4 1.4M19.1 4.9l-1.4 1.4"/></svg></span>
                <span data-ico="dark"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg></span>
                <span data-ico="system"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8M12 17v4"/></svg></span>
            </button>
            @auth
                <a class="btn sm" href="/">Panelim</a>
            @else
                <a class="link" href="/login">Kirish</a>
                <a class="btn sm" href="/register">Boshlash</a>
            @endauth
            <details class="burger">
                <summary aria-label="Menyu"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></summary>
                <div>
                    @foreach ($menu as $href => $label)<a href="{{ $href }}">{{ $label }}</a>@endforeach
                    <a href="/xavfsizlik">Xavfsizlik</a><a href="/savollar">Savollar</a><a href="/login">Kirish</a>
                </div>
            </details>
        </div>
    </div>
</header>

<main>@yield('content')</main>

<footer class="foot">
    <div class="wrap fcols">
        <div>
            <a class="logo" href="/" style="font-size:22px"><img src="/assets/logo.svg" width="26" height="26" alt="">Bilig<b>AI</b></a>
            <p style="margin-top:8px;max-width:300px">O'quv markazlari, o'quvchilar, o'qituvchilar va ota-onalar uchun ta'lim platformasi.</p>
        </div>
        <div><b>Kimlar uchun</b><a href="/markazlar">O'quv markazlari</a><a href="/oquvchilar">O'quvchilar</a><a href="/oqituvchilar">O'qituvchilar</a><a href="/ota-onalar">Ota-onalar</a></div>
        <div><b>Platforma</b><a href="/imkoniyatlar">Imkoniyatlar</a><a href="/kurslar">Kurslar</a><a href="/tariflar">Tariflar</a><a href="/xavfsizlik">Xavfsizlik</a><a href="/savollar">Savollar</a><a href="/yangiliklar">Yangiliklar</a></div>
        <div><b>Boshlash</b><a href="/register">Markaz ochish</a><a href="/oqituvchi-arizasi">O'qituvchi arizasi</a><a href="/login">Kirish</a></div>
    </div>
    <div class="wrap"><p class="copy">© {{ date('Y') }} BiligAI. Barcha huquqlar himoyalangan.</p></div>
</footer>
</body>
</html>
