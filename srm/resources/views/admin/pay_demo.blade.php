<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <title>{{ $p->provider === 'CLICK' ? 'Click' : 'Payme' }} — demo to'lov</title>
    <meta name="color-scheme" content="light dark">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/app.css?v={{ @filemtime(public_path('assets/app.css')) ?: 1 }}">
    @php $click = $p->provider === 'CLICK'; $color = $click ? '#0098d9' : '#00a8a8'; @endphp
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px}
        .box{background:var(--card);border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow-md);max-width:420px;width:100%;overflow:hidden}
        .top{background:{{ $color }};color:#fff;padding:20px 24px;font-weight:800;font-size:22px;display:flex;justify-content:space-between;align-items:center}
        .demo{background:var(--amber-bg);color:var(--amber);font-size:12px;font-weight:700;padding:8px 24px;text-align:center}
        .body{padding:24px;display:grid;gap:14px}
        .row{display:flex;justify-content:space-between;gap:10px;font-size:14px}
        .row span{color:var(--muted)}
        .amt{font-size:30px;font-weight:800;text-align:center;margin:6px 0}
        .box button.pay,.box button.no{width:100%;border:0;border-radius:12px;padding:14px;font-weight:700;font-size:16px;font-family:inherit;cursor:pointer}
        .pay{background:{{ $color }};color:#fff}
        .no{background:var(--bg-subtle);color:var(--text-2);margin-top:8px}
    </style>
</head>
<body>
<x-theme-toggle class="icon-btn theme-float" />
<div class="box">
    <div class="top"><span>{{ $click ? 'Click' : 'Payme' }}</span><span style="font-size:13px;font-weight:600">Xavfsiz to'lov</span></div>
    <div class="demo">DEMO — haqiqiy pul yechilmaydi. Haqiqiy {{ $click ? 'Click' : 'Payme' }} ulanmagan.</div>
    <div class="body">
        <div class="amt">{{ number_format($p->amount, 0, '', ' ') }} so'm</div>
        <div class="row"><span>Xizmat</span><b>BiligAI — {{ $p->plan_name }}</b></div>
        <div class="row"><span>Muddat</span><b>{{ $p->months }} oy</b></div>
        <div class="row"><span>Markaz</span><b>{{ $center }}</b></div>
        <div class="row"><span>To'lov raqami</span><b>{{ $p->external_id }}</b></div>
        <form method="post" action="/admin/billing/pay/{{ $p->id }}/confirm">@csrf<button class="pay" type="submit">To'lovni tasdiqlash (demo)</button></form>
        <form method="post" action="/admin/billing/pay/{{ $p->id }}/cancel">@csrf<button class="no" type="submit">Bekor qilish</button></form>
    </div>
</div>
</body>
</html>
