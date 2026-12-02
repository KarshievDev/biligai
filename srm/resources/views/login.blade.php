<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <title>Kirish — BiligAI</title>
    <meta name="color-scheme" content="light dark">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/app.css?v={{ @filemtime(public_path('assets/app.css')) ?: 1 }}">
</head>
<body>
<x-theme-toggle class="icon-btn theme-float" />
<div class="auth-shell">
    <section class="auth-hero" aria-hidden="true">
        <div>
            <div class="brand">
                <span class="brand-mark" style="background:none;box-shadow:none"><img src="/assets/logo.svg" width="34" height="34" alt=""></span>
                <span>BiligAI</span>
            </div>
        </div>
        <div class="auth-hero-copy">
            <span class="badge brand" style="background:rgba(99,102,241,.2);color:#c7d2fe">O'quv markazlari platformasi</span>
            <h1>Diqqatni jamlagan sinf, shaffof natijalar.</h1>
            <p>Dars davomati, jonli QR fokus nazorati, baholar va ota-onalar monitoringi — barchasi yagona tezkor tizimda.</p>
            <div class="auth-features">
                <div class="auth-feat">
                    <span class="auth-feat-ico"><x-icon name="qr-code" size="17" /></span>
                    <span>Har 20 soniyada yangilanuvchi xavfsiz QR davomat</span>
                </div>
                <div class="auth-feat">
                    <span class="auth-feat-ico"><x-icon name="lock" size="17" /></span>
                    <span>Dars paytida o'quvchi telefonini boshqariluvchi fokus rejimi</span>
                </div>
                <div class="auth-feat">
                    <span class="auth-feat-ico"><x-icon name="heart" size="17" /></span>
                    <span>Ota-onalar uchun real vaqtda farzand holati va baholar</span>
                </div>
            </div>
        </div>
        <div class="muted" style="color:#64748b">BiligAI · Ta'lim ekotizimi</div>
    </section>

    <section class="auth-pane">
        <form class="card login-card" method="post" action="/login">
            @csrf
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px">
                <span class="brand-mark" style="background:none;box-shadow:none"><img src="/assets/logo.svg" width="34" height="34" alt=""></span>
                <div>
                    <div style="font-weight:800;font-size:18px;letter-spacing:-0.02em">BiligAI</div>
                    <div class="muted" style="font-size:12.5px">Veb-panelga kirish</div>
                </div>
            </div>

            <h1 style="font-size:22px;margin-bottom:4px">Xush kelibsiz</h1>
            <p class="sub" style="margin-bottom:20px">Davom etish uchun telefon raqamingiz va parolingizni kiriting.</p>

            @if ($errors->any())
                <div class="flash err" role="alert">
                    <div class="flash-body">
                        <x-icon name="alert" size="18" />
                        <div>{{ $errors->first() }}</div>
                    </div>
                </div>
            @endif

            <div style="margin-bottom:14px">
                <label>Telefon raqam
                    <div class="input-wrap has-left">
                        <span class="input-ico-left"><x-icon name="phone-call" size="16" /></span>
                        <input name="phone" value="{{ old('phone') }}" placeholder="+998 90 123 45 67" autocomplete="username" inputmode="tel" required autofocus>
                    </div>
                </label>
            </div>

            <div style="margin-bottom:18px">
                <label>Parol
                    <div class="input-wrap has-left has-right">
                        <span class="input-ico-left"><x-icon name="lock" size="16" /></span>
                        <input type="password" name="password" autocomplete="current-password" placeholder="••••••••" required>
                        <button type="button" class="input-btn-right" data-toggle-pass aria-label="Parolni ko'rsatish">
                            <span data-eye><x-icon name="eye" size="16" /></span>
                            <span data-eye-off style="display:none"><x-icon name="eye-off" size="16" /></span>
                        </button>
                    </div>
                </label>
            </div>

            <button class="btn lg" style="width:100%" type="submit">
                <span>Hisobga kirish</span>
                <x-icon name="arrow-right" size="17" />
            </button>

            <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--line);display:flex;gap:10px;align-items:flex-start">
                <span style="color:var(--brand);margin-top:2px"><x-icon name="smartphone" size="16" /></span>
                <p class="muted" style="margin:0;font-size:12.5px">O'quvchilar uchun mobil ilova mavjud. Veb-panel administrator, o'qituvchi va ota-onalar uchun mo'ljallangan.</p>
            </div>
        </form>
    </section>
</div>
<script src="/assets/app.js?v={{ @filemtime(public_path('assets/app.js')) ?: 1 }}"></script>
</body>
</html>
