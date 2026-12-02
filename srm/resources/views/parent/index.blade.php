@extends('layouts.app')
@section('title', 'Farzandlarim — BiligAI')
@section('crumb', 'Farzandlarim')
@section('content')
@php
    $relLabel = ['FATHER' => 'Farzand (Ota)', 'MOTHER' => 'Farzand (Ona)', 'GUARDIAN' => 'Vasiylik', 'OTHER' => 'Bog\'langan'];
@endphp
<div class="page-head">
    <div>
        <h1>Farzandlarim</h1>
        <p class="sub">Davomat, baholar, uyga vazifa va telefon holatini real vaqtda kuzating</p>
    </div>
    <a class="btn ghost" href="/parent/requests"><x-icon name="phone-call" size="15" />Kontakt so'rovlari</a>
</div>

@if ($kids->isEmpty())
    <div class="card empty">
        <div class="empty-ico"><x-icon name="heart" size="22" /></div>
        <div><b>Sizga farzand biriktirilmagan</b></div>
        <div class="muted">Hisobingizni farzandingizga bog'lash uchun markaz administratoriga murojaat qiling.</div>
    </div>
@else
    <div class="grid g3">
        @foreach ($kids as $k)
            @php
                $parts = preg_split('/\s+/u', trim((string) $k->full_name)) ?: ['F'];
                $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
            @endphp
            <a href="/parent/children/{{ $k->id }}" class="kpi-card">
                <div>
                    <div class="kpi-top">
                        <div class="avatar lg teal">{{ $ini }}</div>
                        <span class="badge brand plain">{{ $relLabel[$k->relation] ?? $k->relation }}</span>
                    </div>
                    <div style="font-size:18px;font-weight:800;letter-spacing:-0.015em">{{ $k->full_name }}</div>
                </div>
                <div class="kpi-foot" style="margin-top:16px">
                    Monitoringni ochish <x-icon name="arrow-right" size="14" />
                </div>
            </a>
        @endforeach
    </div>
@endif
@endsection
