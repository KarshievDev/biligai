<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <title>Markazni tanlang — BiligAI</title>
    <meta name="color-scheme" content="light dark">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link rel="stylesheet" href="/assets/app.css?v={{ @filemtime(public_path('assets/app.css')) ?: 1 }}">
</head>
<body>
<x-theme-toggle class="icon-btn theme-float" />
<div class="auth-shell">
    <section class="auth-pane" style="margin:auto">
        <div class="card login-card">
            <h1 style="font-size:22px;margin-bottom:4px">Qaysi hisob bilan kirasiz?</h1>
            <p class="sub" style="margin-bottom:18px">Bu telefon raqam bir nechta markazda ro'yxatdan o'tgan.</p>
            @foreach ($accounts as $a)
                <form method="post" action="/login/choose" style="margin-bottom:10px">
                    @csrf
                    <input type="hidden" name="user_id" value="{{ $a['id'] }}">
                    <button class="btn lg" style="width:100%;justify-content:space-between" type="submit">
                        <span>{{ $a['centerName'] }}</span>
                        <span style="opacity:.8;font-weight:500">{{ $a['roleLabel'] }}</span>
                    </button>
                </form>
            @endforeach
            <a href="/login" class="muted" style="font-size:12.5px">← Boshqa raqam bilan kirish</a>
        </div>
    </section>
</div>
</body>
</html>
