@extends('layouts.app')
@section('title', $room->name.' — Dars jadvali')
@section('crumb', 'Xona: '.$room->name)
@section('content')
@use('App\Support\Fmt')
@php
    $days = \App\Services\ScheduleService::DAYS;
    $st = ['LIVE' => ['green', 'Jarayonda'], 'ENDED' => ['', 'Yakunlangan'], 'SCHEDULED' => ['blue', 'Rejalashtirilgan'], 'CANCELLED' => ['red', 'Bekor']];
    $total = array_sum(array_map('count', $week));
@endphp
<a class="back-link" href="/admin/schedule"><x-icon name="arrow-left" size="15" /> Barcha xonalar</a>
<div class="page-head">
    <div>
        <h1>{{ $room->name }}</h1>
        <p class="sub">Haftalik dars jadvali{{ $room->capacity ? ' · sig\'im: '.$room->capacity : '' }}</p>
    </div>
    <span class="badge brand plain">Haftada {{ $total }} dars</span>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="calendar" size="18" /> Hafta kunlari bo'yicha</h2></div>
    @if ($total === 0)
        <p class="muted">Bu xonaga hali dars biriktirilmagan. Guruh sahifasida jadvalga kun qo'shganda shu xonani tanlang.</p>
    @endif
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
        @foreach ($days as $k => $name)
            <div style="border:1px solid {{ $k === $todayIso ? 'var(--brand)' : 'var(--line)' }};border-radius:12px;padding:12px;background:var(--card)">
                <div style="font-weight:700;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center">
                    {{ $name }} @if ($k === $todayIso)<span class="badge brand">Bugun</span>@endif
                </div>
                @forelse ($week[$k] as $s)
                    <a href="/admin/groups/{{ $s->group_id }}" style="display:block;text-decoration:none;color:inherit;padding:8px 10px;margin-bottom:6px;border-radius:9px;background:var(--brand-soft)">
                        <div class="num" style="font-weight:700;font-size:13px">{{ $s->start_time }}–{{ $s->end_time }}</div>
                        <div style="font-weight:600">{{ $s->group_name }}</div>
                        <div class="muted" style="font-size:12.5px">{{ $s->subject }} · {{ $s->teacher }}</div>
                    </a>
                @empty
                    <div class="muted" style="font-size:13px">Dars yo'q</div>
                @endforelse
            </div>
        @endforeach
    </div>
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <h2 style="margin:0"><x-icon name="clock" size="18" /> Aniq kun: {{ \Carbon\Carbon::parse($date)->format('d.m.Y') }}</h2>
        <form method="get" class="row" style="align-items:center" data-no-lock>
            <input type="date" name="date" value="{{ $date }}" style="margin-top:0">
            <button class="btn ghost" type="submit">Ko'rish</button>
        </form>
    </div>
    @if (empty($day))
        <div class="empty"><div class="muted">Bu kuni xonada dars yo'q</div></div>
    @else
        <div class="table-wrap"><table>
            <thead><tr><th>Vaqt</th><th>Guruh</th><th>Fan</th><th>O'qituvchi</th><th>Holat</th></tr></thead>
            <tbody>
            @foreach ($day as $l)
                @php [$tone, $label] = $st[$l->status] ?? ['', $l->status]; @endphp
                <tr>
                    <td class="num" style="white-space:nowrap"><b>{{ Fmt::time($l->planned_start_at) }}–{{ Fmt::time($l->planned_end_at) }}</b></td>
                    <td><a href="/admin/groups/{{ $l->group_id }}">{{ $l->group_name }}</a></td>
                    <td>{{ $l->subject }}</td>
                    <td>{{ $l->teacher }}</td>
                    <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>
@endsection
