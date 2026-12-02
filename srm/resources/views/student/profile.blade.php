@extends('layouts.app')
@section('title', 'Profilim — BiligAI')
@section('crumb', 'Profilim')
@section('content')
@php
    $u = auth()->user();
    $parts = preg_split('/\s+/u', trim((string) $u->full_name)) ?: ['O'];
    $ini = mb_strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    $rel = ['FATHER' => 'Ota', 'MOTHER' => 'Ona', 'GUARDIAN' => 'Vasiy', 'OTHER' => 'Boshqa'];
@endphp
<div class="page-head">
    <div>
        <h1>Profilim</h1>
        <p class="sub">O'zlashtirish ko'rsatkichlari, markazdagi reyting, imtihonlar natijalari va shaxsiy ma'lumotlar</p>
    </div>
</div>

@include('student._analytics', ['a' => $analytics, 'canOpenExam' => true])

<div class="grid g2">
    <div class="card">
        <div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">
            <div class="avatar" style="width:64px;height:64px;font-size:22px">{{ $ini }}</div>
            <div><div style="font-size:20px;font-weight:800">{{ $u->full_name }}</div><div class="muted">O'quvchi · {{ $center }}</div></div>
        </div>
        <div style="display:grid;gap:10px">
            <div style="display:flex;justify-content:space-between"><span class="muted">Telefon</span><b class="num">{{ $u->phone }}</b></div>
            <div style="display:flex;justify-content:space-between"><span class="muted">O'quvchi kodi</span><b>{{ $u->student_code ?: '—' }}</b></div>
            <div style="display:flex;justify-content:space-between"><span class="muted">Ota-ona</span><b>@forelse ($parents as $p){{ $p->full_name }} ({{ $rel[$p->relation] ?? $p->relation }})@if (!$loop->last), @endif @empty — @endforelse</b></div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin:22px 0 8px">
            <span style="font-weight:700">Guruhlarim</span>
            <a class="btn ghost sm" href="/student/chat"><x-icon name="message-circle" size="14" /> Barcha chatlar</a>
        </div>
        @forelse ($groups as $g)
            <div style="padding:9px 0;border-top:1px solid var(--line-soft);display:flex;justify-content:space-between;align-items:center;gap:10px">
                <div>
                    <b>{{ $g->name }}</b> <span class="muted">· {{ $g->subject }}</span>
                    <div class="muted" style="font-size:13px">{{ $g->teacher }}{{ $g->room ? ' · '.$g->room : '' }}</div>
                </div>
                <a class="btn soft sm" href="/student/groups/{{ $g->id }}/chat"><x-icon name="message-circle" size="14" /> Chat</a>
            </div>
        @empty
            <p class="muted">Hali guruhga qo'shilmagansiz.</p>
        @endforelse
    </div>

    <div class="card" style="align-self:start">
        <div class="card-head"><h2><x-icon name="key" size="18" /> Parolni almashtirish</h2></div>
        <form method="post" action="/student/profile/password" style="display:grid;gap:12px">
            @csrf
            <label>Joriy parol<input type="password" name="old_password" autocomplete="current-password" required></label>
            <label>Yangi parol (kamida 8 belgi)<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
            <label>Yangi parolni takrorlang<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></label>
            <div><button class="btn" type="submit">Saqlash</button></div>
        </form>
        <p class="muted" style="margin-top:12px;font-size:13px">Parolni o'zgartirgach, administrator uni endi ko'ra olmaydi.</p>
    </div>
</div>
@endsection
