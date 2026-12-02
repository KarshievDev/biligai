@extends('layouts.app')
@section('title', "O'quv markazlari — BiligAI")
@section('crumb', "O'quv markazlari")
@section('content')
@php
    $tzs = ['Asia/Tashkent' => 'Toshkent (UTC+5)', 'Asia/Samarkand' => 'Samarqand', 'Asia/Almaty' => 'Almati', 'Europe/Moscow' => 'Moskva', 'UTC' => 'UTC'];
    $today = now()->format('Y-m-d');
@endphp
<div class="page-head">
    <div>
        <h1>O'quv markazlari</h1>
        <p class="sub">Platformadagi barcha markazlar (tenant) va ularning obunasi</p>
    </div>
</div>

<div class="grid g4" style="margin-bottom:20px">
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Markazlar</span><span class="kpi-ico"><x-icon name="layers" size="19" /></span></div><div class="stat">{{ $totals['centers'] }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Faol</span><span class="kpi-ico green"><x-icon name="check-circle" size="19" /></span></div><div class="stat">{{ $totals['active'] }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">O'quvchilar</span><span class="kpi-ico blue"><x-icon name="users" size="19" /></span></div><div class="stat">{{ $totals['students'] }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">O'qituvchilar</span><span class="kpi-ico amber"><x-icon name="graduation-cap" size="19" /></span></div><div class="stat">{{ $totals['teachers'] }}</div></div>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="plus" size="18" /> Yangi o'quv markazi</h2></div>
    <form method="post" action="/super/centers" class="grid g4" style="align-items:end">
        @csrf
        <label>Markaz nomi<input name="name" value="{{ old('name') }}" required></label>
        <label>Vaqt zonasi
            <select name="timezone">@foreach ($tzs as $k => $v)<option value="{{ $k }}" @selected(old('timezone', 'Asia/Tashkent') === $k)>{{ $v }}</option>@endforeach</select>
        </label>
        <label>Markaz telefoni<input name="phone" value="{{ old('phone') }}" inputmode="tel"></label>
        <label>Obuna tugashi (bo'sh = cheksiz)<input type="date" name="valid_until" value="{{ old('valid_until') }}"></label>
        <label>Manzil<input name="address" value="{{ old('address') }}"></label>
        <label>Izoh<input name="note" value="{{ old('note') }}"></label>
        <div style="grid-column:1/-1;font-weight:700;margin-top:6px">Markaz egasi (birinchi akkaunt)</div>
        <label>Roli
            <select name="owner_role"><option value="DIRECTOR" @selected(old('owner_role') !== 'ADMIN')>Direktor</option><option value="ADMIN" @selected(old('owner_role') === 'ADMIN')>Administrator</option></select>
        </label>
        <label>F.I.Sh<input name="owner_name" value="{{ old('owner_name') }}" required></label>
        <label>Telefon (login)<input name="owner_phone" value="{{ old('owner_phone') }}" inputmode="tel" placeholder="+998 90 123 45 67" required></label>
        <label>Parol (kamida 8 belgi)<input type="password" name="owner_password" minlength="8" required autocomplete="new-password"></label>
        <div><button class="btn" type="submit"><x-icon name="plus" size="16" />Markaz qo'shish</button></div>
    </form>
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line)">
        <form method="get" class="row" style="align-items:center" data-no-lock>
            <input name="q" value="{{ $search }}" placeholder="Markaz nomi…" style="margin-top:0;width:260px">
            <button class="btn ghost" type="submit">Qidirish</button>
            @if ($search)<a class="btn ghost" href="/super">Tozalash</a>@endif
        </form>
    </div>
    @if (empty($centers))
        <div class="empty"><div><b>Hozircha markaz yo'q</b></div><div class="muted">Yuqoridagi forma orqali birinchi markazni qo'shing.</div></div>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Markaz</th><th>O'quvchi</th><th>O'qituvchi</th><th>Obuna</th><th>Holat</th><th style="text-align:right">Amal</th></tr></thead>
            <tbody>
            @foreach ($centers as $c)
                @php $expired = $c->valid_until && $c->valid_until < $today; @endphp
                <tr>
                    <td><a href="/super/centers/{{ $c->id }}" style="font-weight:600">{{ $c->name }}</a><div class="muted" style="font-size:12px">{{ $c->address ?: $c->timezone }}</div></td>
                    <td class="num">{{ $c->students }}</td>
                    <td class="num">{{ $c->teachers }}</td>
                    <td>@if ($c->valid_until)<span class="badge {{ $expired ? 'red' : 'plain' }}">{{ $c->valid_until }}{{ $expired ? ' (tugagan)' : '' }}</span>@else<span class="muted">Cheksiz</span>@endif</td>
                    <td><span class="badge {{ $c->status === 'ACTIVE' ? 'green' : 'red' }}">{{ $c->status === 'ACTIVE' ? 'Faol' : "To'xtatilgan" }}</span></td>
                    <td style="text-align:right;white-space:nowrap">
                        <a class="btn ghost sm" href="/super/centers/{{ $c->id }}">Ochish</a>
                        <form method="post" action="/super/centers/{{ $c->id }}/toggle" style="display:inline" onsubmit="return confirm('Markaz holatini o\'zgartirasizmi?')">
                            @csrf
                            <button class="btn {{ $c->status === 'ACTIVE' ? 'danger-soft' : 'soft' }} sm" type="submit">{{ $c->status === 'ACTIVE' ? "To'xtatish" : 'Faollashtirish' }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
