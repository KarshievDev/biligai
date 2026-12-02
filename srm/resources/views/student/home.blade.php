@extends('layouts.app')
@section('title', 'Bosh sahifa — BiligAI')
@section('crumb', 'Bosh sahifa')
@section('content')
@use('App\Support\Fmt')
@php
    $first = explode(' ', trim(auth()->user()->full_name))[1] ?? auth()->user()->full_name;
    $pc = fn ($v) => $v === null ? '—' : $v.'%';
@endphp
<div class="page-head">
    <div>
        <h1>Salom, {{ $first }}</h1>
        <p class="sub">Bugungi darslar, vazifalar va natijalaringiz</p>
    </div>
</div>

<div class="grid g4" style="margin-bottom:20px">
    <a href="/student/grades" class="kpi-card"><div class="kpi-top"><span class="kpi-label">Davomat</span><span class="kpi-ico green"><x-icon name="check-circle" size="19" /></span></div><div class="stat">{{ $pc($att['percent']) }}</div><div class="kpi-foot">Batafsil <x-icon name="arrow-right" size="14" /></div></a>
    <a href="/student/grades" class="kpi-card"><div class="kpi-top"><span class="kpi-label">O'rtacha baho</span><span class="kpi-ico"><x-icon name="award" size="19" /></span></div><div class="stat">{{ $pc($avg) }}</div><div class="kpi-foot">Baholarim <x-icon name="arrow-right" size="14" /></div></a>
    <a href="/student/homework" class="kpi-card"><div class="kpi-top"><span class="kpi-label">Topshirilmagan vazifa</span><span class="kpi-ico amber"><x-icon name="file-text" size="19" /></span></div><div class="stat">{{ $openHwCount }}</div><div class="kpi-foot">Vazifalar <x-icon name="arrow-right" size="14" /></div></a>
    <a href="/student/exams" class="kpi-card"><div class="kpi-top"><span class="kpi-label">Yaqin imtihonlar</span><span class="kpi-ico blue"><x-icon name="clipboard" size="19" /></span></div><div class="stat">{{ count($exams) }}</div><div class="kpi-foot">Imtihonlar <x-icon name="arrow-right" size="14" /></div></a>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head"><h2><x-icon name="calendar" size="18" /> Yaqin darslar</h2><a class="btn ghost sm" href="/student/schedule">Jadval</a></div>
        @forelse ($lessons as $l)
            <div class="item-row" style="display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid var(--line-soft)">
                <div>
                    <div style="font-weight:600">{{ $l->subject }} <span class="muted" style="font-weight:500">· {{ $l->group_name }}</span></div>
                    <div class="muted" style="font-size:13px">{{ $l->teacher }}{{ $l->room ? ' · '.$l->room : '' }}</div>
                </div>
                <div style="text-align:right;white-space:nowrap">
                    <div class="num" style="font-weight:600">{{ Fmt::time($l->planned_start_at) }}–{{ Fmt::time($l->planned_end_at) }}</div>
                    <div class="muted" style="font-size:12.5px">{{ Fmt::date($l->planned_start_at) }}@if ($l->status === 'LIVE') · <span class="badge green">Jarayonda</span>@endif</div>
                </div>
            </div>
        @empty
            <p class="muted">Yaqin darslar yo'q.</p>
        @endforelse
    </div>

    <div style="display:grid;gap:20px;align-content:start">
        <div class="card">
            <div class="card-head"><h2><x-icon name="file-text" size="18" /> Ochiq vazifalar</h2><a class="btn ghost sm" href="/student/homework">Hammasi</a></div>
            @forelse ($openHw as $h)
                <div style="padding:9px 0;border-top:1px solid var(--line-soft)">
                    <div style="font-weight:600">{{ $h->title }}</div>
                    <div class="muted" style="font-size:13px">{{ $h->group_name }} · muddat: {{ Fmt::dt($h->due_at) }}</div>
                </div>
            @empty
                <p class="muted">Hamma vazifa topshirilgan.</p>
            @endforelse
        </div>
        <div class="card">
            <div class="card-head"><h2><x-icon name="award" size="18" /> Oxirgi baholar</h2></div>
            @forelse ($recentGrades as $g)
                <div style="display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-top:1px solid var(--line-soft)">
                    <span>{{ $g->group_name }} <span class="muted">· {{ ['ACTIVITY' => 'Faollik', 'HOMEWORK' => 'Vazifa', 'EXAM' => 'Imtihon'][$g->kind] ?? $g->kind }}</span></span>
                    <b class="num">{{ $g->score + 0 }}/{{ $g->max_score + 0 }}</b>
                </div>
            @empty
                <p class="muted">Hali baholar yo'q.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
