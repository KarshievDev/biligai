@extends('layouts.app')
@section('title', 'Dars jadvali — BiligAI')
@section('crumb', 'Dars jadvali')
@section('content')
@php $days = \App\Services\ScheduleService::DAYS; $total = array_sum(array_map('count', $week)); @endphp
<div class="page-head">
    <div>
        <h1>Dars jadvali</h1>
        <p class="sub">Haftalik jadvalingiz: qaysi kuni, soat nechada va qaysi xonada</p>
    </div>
    <span class="badge brand plain">Haftada {{ $total }} dars</span>
</div>
@if ($total === 0)
    <div class="card"><div class="empty"><div class="muted">Sizga hali guruh yoki jadval biriktirilmagan.</div></div></div>
@else
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px">
    @foreach ($days as $k => $name)
        <div style="border:1px solid {{ $k === $todayIso ? 'var(--brand)' : 'var(--line)' }};border-radius:12px;padding:12px;background:var(--card)">
            <div style="font-weight:700;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center">{{ $name }} @if ($k === $todayIso)<span class="badge brand">Bugun</span>@endif</div>
            @forelse ($week[$k] as $s)
                <div style="padding:8px 10px;margin-bottom:6px;border-radius:9px;background:var(--brand-soft)">
                    <div class="num" style="font-weight:700;font-size:13px">{{ $s->start_time }}–{{ $s->end_time }}</div>
                    <div style="font-weight:600">{{ $s->subject }}</div>
                    <div class="muted" style="font-size:12.5px">{{ $s->teacher }}{{ $s->room ? ' · '.$s->room : '' }}</div>
                </div>
            @empty
                <div class="muted" style="font-size:13px">Dars yo'q</div>
            @endforelse
        </div>
    @endforeach
</div>
@endif
@endsection
