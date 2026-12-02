@extends('layouts.app')
@section('title', 'Qurilmalar — BiligAI')
@section('crumb', 'Qurilmalar')
@section('content')
@use('App\Support\Fmt')
@php
    $fullCount = $devices->whereIn('enforcement_mode', ['ANDROID_DEVICE_OWNER', 'IOS_MDM_SINGLE_APP'])->count();
    $partialCount = $devices->whereIn('enforcement_mode', ['ANDROID_ACCESSIBILITY', 'IOS_SCREENTIME'])->count();
@endphp
<div class="page-head">
    <div>
        <h1>Qurilmalar</h1>
        <p class="sub">Har bir qurilmaning bloklash darajasi (enforcement mode) va faolligi</p>
    </div>
</div>

<div class="grid g3" style="margin-bottom:18px">
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Jami qurilmalar</span>
            <span class="kpi-ico"><x-icon name="smartphone" size="18" /></span>
        </div>
        <div class="stat">{{ $devices->count() }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">To'liq nazorat (DO / MDM)</span>
            <span class="kpi-ico green"><x-icon name="shield" size="18" /></span>
        </div>
        <div class="stat">{{ $fullCount }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Qisman nazorat (BYOD)</span>
            <span class="kpi-ico amber"><x-icon name="alert" size="18" /></span>
        </div>
        <div class="stat">{{ $partialCount }}</div>
    </div>
</div>

<div class="card flush">
    @if ($devices->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="smartphone" size="22" /></div>
            <div><b>Qurilmalar hali ro'yxatdan o'tmagan</b></div>
            <div class="muted">O'quvchilar mobil ilovaga kirgach, qurilmalar shu yerda ko'rinadi.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Foydalanuvchi</th>
                        <th>Platforma</th>
                        <th>Model</th>
                        <th>Bloklash darajasi</th>
                        <th>Oxirgi faollik</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($devices as $d)
                    <tr>
                        <td><b>{{ $d->full_name }}</b></td>
                        <td><span class="badge plain">{{ $d->platform }} {{ $d->os_version }}</span></td>
                        <td class="muted">{{ $d->model ?: '—' }}</td>
                        <td>{!! Fmt::mode($d->enforcement_mode) !!}</td>
                        <td class="num muted">{{ Fmt::dt($d->last_seen_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
