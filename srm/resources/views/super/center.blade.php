@extends('layouts.app')
@section('title', $c->name.' — BiligAI')
@section('crumb', $c->name)
@section('content')
@php
    $tzs = ['Asia/Tashkent' => 'Toshkent (UTC+5)', 'Asia/Samarkand' => 'Samarqand', 'Asia/Almaty' => 'Almati', 'Europe/Moscow' => 'Moskva', 'UTC' => 'UTC'];
    if (!isset($tzs[$c->timezone])) { $tzs[$c->timezone] = $c->timezone; }
    $names = ['DIRECTOR' => 'Direktor', 'ADMIN' => 'Administrator'];
@endphp
<div class="page-head">
    <div>
        <h1>{{ $c->name }}</h1>
        <p class="sub"><a href="/super">← Barcha markazlar</a> ·
            <span class="badge {{ $usable ? 'green' : 'red' }}">{{ $usable ? 'Ishlayapti' : ($c->status === 'ACTIVE' ? 'Obuna tugagan' : "To'xtatilgan") }}</span></p>
    </div>
    <form method="post" action="/super/centers/{{ $c->id }}/toggle" onsubmit="return confirm('Markaz holatini o\'zgartirasizmi? To\'xtatilsa barcha foydalanuvchilar chiqarib yuboriladi.')">
        @csrf
        <button class="btn {{ $c->status === 'ACTIVE' ? 'danger-soft' : '' }}" type="submit">{{ $c->status === 'ACTIVE' ? "Markazni to'xtatish" : 'Faollashtirish' }}</button>
    </form>
</div>

<div class="grid g4" style="margin-bottom:20px">
    @foreach (['DIRECTOR' => 'Direktorlar', 'ADMIN' => 'Adminlar', 'TEACHER' => "O'qituvchilar", 'STUDENT' => "O'quvchilar", 'PARENT' => 'Ota-onalar', 'GROUPS' => 'Guruhlar'] as $k => $label)
        <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">{{ $label }}</span></div><div class="stat">{{ $counts[$k] }}</div></div>
    @endforeach
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head"><h2>Markaz ma'lumotlari</h2></div>
        <form method="post" action="/super/centers/{{ $c->id }}" class="grid g2">
            @csrf
            <label>Nomi<input name="name" value="{{ old('name', $c->name) }}" required></label>
            <label>Vaqt zonasi<select name="timezone">@foreach ($tzs as $k => $v)<option value="{{ $k }}" @selected($c->timezone === $k)>{{ $v }}</option>@endforeach</select></label>
            <label>Telefon<input name="phone" value="{{ old('phone', $c->phone) }}"></label>
            <label>Obuna tugashi<input type="date" name="valid_until" value="{{ old('valid_until', $c->valid_until) }}"></label>
            <label>Manzil<input name="address" value="{{ old('address', $c->address) }}"></label>
            <label>Izoh<input name="note" value="{{ old('note', $c->note) }}"></label>
            <div><button class="btn" type="submit">Saqlash</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><h2>Direktor va administratorlar</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>F.I.Sh</th><th>Rol</th><th>Telefon</th><th>Holat</th><th>Parol</th></tr></thead>
                <tbody>
                @forelse ($staff as $s)
                    <tr>
                        <td>{{ $s->full_name }}</td>
                        <td><span class="badge brand plain">{{ $names[$s->role] ?? $s->role }}</span></td>
                        <td class="num">{{ $s->phone }}</td>
                        <td><span class="badge {{ $s->status === 'ACTIVE' ? 'green' : 'red' }}">{{ $s->status === 'ACTIVE' ? 'Faol' : 'Bloklangan' }}</span></td>
                        <td>
                            <details>
                                <summary style="cursor:pointer;font-size:12px;font-weight:600;color:var(--brand);list-style:none">Yangilash</summary>
                                <form method="post" action="/super/centers/{{ $c->id }}/staff/{{ $s->id }}/password" class="row" style="margin-top:6px">
                                    @csrf
                                    <input type="password" name="password" minlength="8" placeholder="Yangi parol" style="width:140px;margin-top:0" required autocomplete="new-password">
                                    <button class="btn soft sm" type="submit">Saqlash</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Hali yo'q</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <form method="post" action="/super/centers/{{ $c->id }}/staff" class="grid g2" style="margin-top:14px;align-items:end">
            @csrf
            <label>Roli<select name="role"><option value="DIRECTOR">Direktor</option><option value="ADMIN">Administrator</option></select></label>
            <label>F.I.Sh<input name="full_name" required></label>
            <label>Telefon<input name="phone" inputmode="tel" required></label>
            <label>Parol (min 8)<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
            <div><button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button></div>
        </form>
        <p class="muted" style="margin-top:10px;font-size:12.5px">O'qituvchi, o'quvchi va ota-onalarni markaz direktori/administratori o'z panelidan qo'shadi.</p>
    </div>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-head">
        <h2>Obuna</h2>
        <span class="badge {{ $c->is_trial ? 'amber' : 'plain' }}">{{ $plan ? $plan->name : 'Tarif yo\'q' }}{{ $c->is_trial ? ' · sinov' : '' }} · {{ $c->valid_until ?: 'cheksiz' }}</span>
    </div>
    <form method="post" action="/super/centers/{{ $c->id }}/pay" class="grid g4" style="align-items:end;margin-bottom:14px">
        @csrf
        <label>Tarif<select name="plan_id">@foreach ($plans as $pl)<option value="{{ $pl->id }}" @selected($plan && $plan->id === $pl->id)>{{ $pl->name }}</option>@endforeach</select></label>
        <label>Muddat<select name="months"><option value="1">1 oy</option><option value="3">3 oy</option><option value="6">6 oy</option><option value="12">12 oy</option></select></label>
        <div></div>
        <div><button class="btn" type="submit" onclick="return confirm('Qo\'lda to\'lov sifatida obunani uzaytirasizmi?')">Qo'lda uzaytirish</button></div>
    </form>
    @if (!empty($payments))
    <div class="table-wrap"><table>
        <thead><tr><th>Sana</th><th>Tarif</th><th>Muddat</th><th>Summa</th><th>Tur</th><th>Holat</th></tr></thead>
        <tbody>@foreach ($payments as $pm)
            <tr><td class="num">{{ $pm->created_at }}</td><td>{{ $pm->plan_name }}</td><td>{{ $pm->months }} oy</td><td class="num">{{ number_format($pm->amount, 0, '', ' ') }}</td><td>{{ $pm->provider }}{{ $pm->is_demo ? ' (demo)' : '' }}</td><td>{{ $pm->status }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @endif
</div>
@endsection
