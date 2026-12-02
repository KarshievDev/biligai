<!doctype html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/assets/logo.svg" type="image/svg+xml">
    <link rel="icon" href="/assets/favicon.png" sizes="64x64" type="image/png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <title>@yield('title', 'BiligAI')</title>
    <meta name="api-base" content="{{ url('/api/v1') }}">
    <meta name="api-token" content="{{ session('api_token') }}">
    @php $tz = auth()->user()->center_id ? \App\Support\Settings::timezone((int) auth()->user()->center_id) : 'UTC'; @endphp
    <meta name="tz" content="{{ $tz }}">
    <meta name="color-scheme" content="light dark">
    <script src="/assets/theme.js?v={{ @filemtime(public_path('assets/theme.js')) ?: 1 }}"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/app.css?v={{ @filemtime(public_path('assets/app.css')) ?: 1 }}">
</head>
<body>
@php
    $user = auth()->user();
    $role = $user->role;
    $centerRow = $user->center_id ? \Illuminate\Support\Facades\DB::table('centers')->where('id', $user->center_id)->first() : null;
    $centerName = $centerRow?->name;
    $billBanner = null;
    if ($centerRow && in_array($user->role, ['ADMIN', 'DIRECTOR'], true) && !request()->is('admin/billing*')) {
        $bd = \App\Services\BillingService::daysLeft($centerRow);
        if ($bd !== null && $bd >= 0 && ($centerRow->is_trial || $bd <= 7)) {
            $billBanner = ($centerRow->is_trial ? 'Sinov muddati' : 'Obuna').": {$bd} kun qoldi";
        }
    }
    $roleLabel = ['SUPERADMIN' => 'Superadmin', 'DIRECTOR' => 'Direktor', 'ADMIN' => 'Administrator', 'TEACHER' => "O'qituvchi", 'PARENT' => 'Ota-ona', 'STUDENT' => "O'quvchi"][$role] ?? $role;
    $adminNav = [
            ['/admin', 'Bosh sahifa', 'home'],
            ['/admin/users', 'Foydalanuvchilar', 'users'],
            ['/admin/groups', 'Guruhlar', 'layers'],
            ['/admin/schedule', 'Dars jadvali', 'calendar'],
            ['/admin/catalog', 'Fanlar va xonalar', 'book'],
            ['/admin/exams', 'Imtihonlar', 'award'],
            ['/manage/courses', 'Kurslar (onlayn)', 'book'],
            ['/admin/devices', 'Qurilmalar', 'smartphone'],
            ['/teacher', 'Darslar (jonli)', 'radio'],
            ['/admin/billing', 'Obuna va to\'lov', 'award'],
    ];
    $nav = [
        'SUPERADMIN' => [
            ['/super', "O'quv markazlari", 'layers'],
            ['/super/teachers', "O'qituvchi arizalari".(($pc = \App\Services\LearnerService::pendingCount()) ? " ({$pc})" : ''), 'users'],
            ['/super/plans', 'Tariflar', 'award'],
        ],
        'DIRECTOR' => $adminNav,
        'ADMIN' => $adminNav,
        'TEACHER' => $user->center_id ? [
            ['/teacher', 'Bugungi darslar', 'calendar'],
            ['/teacher/groups', 'Guruhlarim', 'layers'],
            ['/teacher/exams', 'Imtihonlar', 'award'],
            ['/teacher/chat', 'Guruh chatlari', 'message-circle'],
            ['/manage/courses', 'Kurslarim (onlayn)', 'book'],
        ] : [
            ['/manage/courses', 'Kurslarim', 'book'],
        ],
        'STUDENT' => [
            ['/student', 'Bosh sahifa', 'home'],
            ['/student/schedule', 'Dars jadvali', 'calendar'],
            ['/student/grades', 'Baho va davomat', 'clipboard'],
            ['/student/homework', 'Uyga vazifa', 'file-text'],
            ['/student/exams', 'Imtihonlar', 'award'],
            ['/student/chat', 'Guruh chatlari', 'message-circle'],
            ['/student/profile', 'Profilim', 'users'],
        ],
        'PARENT' => [
            ['/parent', 'Farzandlarim', 'heart'],
            ['/parent/requests', "Kontakt so'rovlari", 'phone-call'],
        ],
    ][$role] ?? [];

    $parts = preg_split('/\s+/u', trim((string) $user->full_name)) ?: ['F'];
    $initials = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
@endphp
<div class="backdrop" id="backdrop"></div>
<div class="layout">
    <aside class="side" id="side">
        <div class="side-head">
            <a class="brand" href="{{ $nav[0][0] ?? '/' }}">
                <span class="brand-mark" style="background:none;box-shadow:none"><img src="/assets/logo.svg" width="34" height="34" alt=""></span>
                <span>
                    BiligAI
                    <span class="brand-sub">Smart Classroom</span>
                </span>
            </a>
            <button type="button" class="side-close" id="sideClose" aria-label="Menyuni yopish">
                <x-icon name="x" size="18" />
            </button>
        </div>

        <nav class="side-nav" aria-label="Asosiy menyu">
            <div class="side-label">Bo'limlar</div>
            @foreach ($nav as [$href, $label, $ico])
                @php
                    $active = request()->is(ltrim($href, '/')) || ($href !== '/admin' && $href !== '/super' && $href !== '/student' && $href !== '/teacher' && $href !== '/parent' && request()->is(ltrim($href, '/').'/*'));
                @endphp
                <a class="nav {{ $active ? 'on' : '' }}" href="{{ $href }}">
                    <x-icon :name="$ico" size="18" />
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        <div class="side-foot">
            <div class="user-chip">
                <div class="avatar">{{ $initials ?: 'FS' }}</div>
                <div class="user-meta">
                    <div class="user-name">{{ $user->full_name }}</div>
                    <div class="user-role">{{ $roleLabel }}@if ($centerName) · {{ $centerName }}@endif</div>
                </div>
            </div>
            @php $others = array_values(array_filter(\App\Services\AccountService::describe((array) session('linked_accounts', [])), fn ($a) => $a['id'] !== (int) $user->id)); @endphp
            @if ($others)
                <div class="side-label" style="margin-top:10px">Boshqa markazlar</div>
                @foreach ($others as $a)
                    <form method="post" action="/switch-account" data-no-lock style="margin-bottom:6px">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $a['id'] }}">
                        <button class="btn-side-out" type="submit" title="{{ $a['roleLabel'] }}">
                            <x-icon name="layers" size="16" />
                            <span>{{ $a['centerName'] }} · {{ $a['roleLabel'] }}</span>
                        </button>
                    </form>
                @endforeach
            @endif
            <form method="post" action="/logout" data-no-lock>
                @csrf
                <button class="btn-side-out" type="submit">
                    <x-icon name="log-out" size="16" />
                    <span>Chiqish</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="workspace">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-btn" id="menuBtn" aria-label="Menyu">
                    <x-icon name="menu" size="18" />
                </button>
                <span class="crumb-title">@yield('crumb', $roleLabel . ' paneli')</span>
            </div>
            <div class="topbar-right">
                <span class="pill-info">
                    <x-icon name="clock" size="14" />
                    <span>{{ $tz }}</span>
                </span>
                <x-theme-toggle />
            </div>
        </header>

        <main class="main @yield('main_class')">
            @if ($billBanner)
                <div class="flash err" role="status">
                    <div class="flash-body"><x-icon name="alert" size="18" /><div><b>{{ $billBanner }}.</b> <a href="/admin/billing">Obunani yangilash →</a></div></div>
                </div>
            @endif
            @if (session('ok'))
                <div class="flash ok" role="status">
                    <div class="flash-body">
                        <x-icon name="check-circle" size="18" />
                        <div>{{ session('ok') }}</div>
                    </div>
                    <button type="button" class="flash-close" aria-label="Yopish"><x-icon name="x" size="16" /></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="flash err" role="alert">
                    <div class="flash-body">
                        <x-icon name="alert" size="18" />
                        <div>@foreach ($errors->all() as $e){{ $e }}@if (!$loop->last)<br>@endif @endforeach</div>
                    </div>
                    <button type="button" class="flash-close" aria-label="Yopish"><x-icon name="x" size="16" /></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
<script src="/assets/app.js?v={{ @filemtime(public_path('assets/app.js')) ?: 1 }}"></script>
@stack('scripts')
</body>
</html>
