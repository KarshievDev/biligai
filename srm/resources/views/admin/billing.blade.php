@extends('layouts.app')
@section('title', 'Obuna — BiligAI')
@section('crumb', 'Obuna va to\'lov')
@section('content')
@php
    $stateLbl = ['trial' => ['Sinov muddati', 'amber'], 'active' => ['Faol', 'green'], 'expired' => ['Muddati tugagan', 'red'], 'suspended' => ["To'xtatilgan", 'red']][$state] ?? [$state, ''];
    $fmt = fn ($n) => number_format((int) $n, 0, '', ' ');
    $pst = ['PENDING' => ['Kutilmoqda', 'amber'], 'PAID' => ["To'langan", 'green'], 'CANCELLED' => ['Bekor', '']];
    $limit = $plan?->student_limit;
@endphp
<div class="page-head">
    <div>
        <h1>Obuna va to'lov</h1>
        <p class="sub">Tarifingiz, muddat va to'lovlar tarixi</p>
    </div>
</div>

@if ($state === 'expired')
    <div class="flash err" role="alert"><div class="flash-body"><x-icon name="alert" size="18" /><div><b>Obuna muddati tugagan.</b> Panelning boshqa bo'limlari to'lovdan keyin qayta ochiladi.</div></div></div>
@endif

<div class="grid g3" style="margin-bottom:20px">
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Holat</span></div>
        <div style="margin-top:6px"><span class="badge {{ $stateLbl[1] }}">{{ $stateLbl[0] }}</span></div>
        <div class="muted" style="margin-top:8px">{{ $plan ? 'Tarif: '.$plan->name : 'Tarif tanlanmagan' }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Amal qilish muddati</span></div>
        <div class="stat" style="font-size:24px">{{ $c->valid_until ?: 'Cheksiz' }}</div>
        <div class="muted">@if ($daysLeft !== null){{ $daysLeft >= 0 ? $daysLeft.' kun qoldi' : abs($daysLeft).' kun oldin tugagan' }}@endif</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">O'quvchilar</span></div>
        <div class="stat" style="font-size:24px">{{ $students }}{{ $limit ? ' / '.$limit : '' }}</div>
        <div class="muted">{{ $limit ? 'Tarif limiti' : 'Limitsiz' }}</div></div>
</div>

<div class="card">
    <div class="card-head"><h2>Tarif tanlash va to'lash</h2>@if ($demo)<span class="badge amber">DEMO to'lov rejimi</span>@endif</div>
    <form method="post" action="/admin/billing/checkout" class="grid g4" style="align-items:end">
        @csrf
        <label>Tarif
            <select name="plan_id" required>
                @foreach ($plans as $p)
                    <option value="{{ $p->id }}" @selected((int) ($preselect ?: ($plan->id ?? 0)) === (int) $p->id)>{{ $p->name }} — {{ $p->student_limit ? $p->student_limit." o'quvchi" : 'cheksiz' }} — {{ $fmt($p->price_month) }} so'm/oy</option>
                @endforeach
            </select>
        </label>
        <label>Muddat
            <select name="months">
                <option value="1">1 oy</option>
                <option value="3">3 oy (−5%)</option>
                <option value="6">6 oy (−10%)</option>
                <option value="12">12 oy (−15%)</option>
            </select>
        </label>
        <label>To'lov turi
            <select name="provider"><option value="CLICK">Click</option><option value="PAYME">Payme</option></select>
        </label>
        <div><button class="btn" type="submit">To'lovga o'tish <x-icon name="arrow-right" size="16" /></button></div>
    </form>
    @unless ($demo)
        <p class="muted" style="margin-top:10px">Onlayn to'lov hali ulanmagan. Obunani uzaytirish uchun biz bilan bog'laning.</p>
    @endunless
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><b>To'lovlar tarixi</b></div>
    @if (empty($payments))
        <div class="empty"><div class="muted">Hali to'lovlar yo'q</div></div>
    @else
        <div class="table-wrap"><table>
            <thead><tr><th>Sana</th><th>Tarif</th><th>Muddat</th><th>Summa</th><th>Tur</th><th>Holat</th><th></th></tr></thead>
            <tbody>
            @foreach ($payments as $pm)
                <tr>
                    <td class="num">{{ $pm->created_at }}</td>
                    <td>{{ $pm->plan_name }}</td>
                    <td>{{ $pm->months }} oy</td>
                    <td class="num">{{ $fmt($pm->amount) }} so'm</td>
                    <td>{{ $pm->provider }}{{ $pm->is_demo ? ' (demo)' : '' }}</td>
                    <td><span class="badge {{ $pst[$pm->status][1] ?? '' }}">{{ $pst[$pm->status][0] ?? $pm->status }}</span></td>
                    <td style="text-align:right">
                        @if ($pm->status === 'PENDING' && $demo)
                            <a class="btn soft sm" href="/admin/billing/pay/{{ $pm->id }}">Davom ettirish</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>
@endsection
