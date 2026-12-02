<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <title>Mobil ilova kerak — BiligAI</title>
    <meta name="color-scheme" content="light dark">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link rel="stylesheet" href="/assets/app.css?v={{ @filemtime(public_path('assets/app.css')) ?: 1 }}">
</head>
<body>
<x-theme-toggle class="icon-btn theme-float" />
<div class="center">
    <div class="card login-card" style="text-align:center">
        <div class="empty-ico" style="margin:0 auto 14px;width:54px;height:54px;background:var(--brand-soft);color:var(--brand)">
            <x-icon name="smartphone" size="26" />
        </div>
        <h1 style="font-size:20px;margin-bottom:8px">Mobil ilovadan foydalaning</h1>
        <p class="muted" style="margin:0 0 20px">O'quvchi hisobi uchun veb-panel mavjud emas. Darsga kirish va QR skaner qilish uchun BiligAI mobil ilovasiga kiring.</p>
        @auth
            <form method="post" action="/logout">@csrf
                <button class="btn ghost" style="width:100%" type="submit">
                    <x-icon name="log-out" size="16" />
                    <span>Boshqa hisobdan chiqish</span>
                </button>
            </form>
        @endauth
    </div>
</div>
</body>
</html>
