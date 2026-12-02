@extends('layouts.app')
@section('title', 'Dars jadvali — BiligAI')
@section('crumb', 'Dars jadvali')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>Dars jadvali</h1>
        <p class="sub">Xonani tanlang — u yerda qaysi soatda qaysi dars o'tishini ko'rasiz</p>
    </div>
    <a class="btn ghost" href="/admin/catalog"><x-icon name="plus" size="16" />Xona qo'shish</a>
</div>

@if (empty($rooms))
    <div class="card"><div class="empty">
        <div class="empty-ico"><x-icon name="layers" size="22" /></div>
        <div><b>Xonalar yo'q</b></div>
        <div class="muted">Avval "Fanlar va xonalar" bo'limida xona qo'shing.</div>
    </div></div>
@else
<div class="grid g3">
    @foreach ($rooms as $rm)
        <a href="/admin/schedule/rooms/{{ $rm->id }}" class="kpi-card" style="text-decoration:none;color:inherit">
            <div class="kpi-top">
                <span class="kpi-label" style="font-size:16px;font-weight:700;color:var(--text)">{{ $rm->name }}</span>
                <span class="badge {{ $rm->current ? 'red' : 'green' }}">{{ $rm->current ? 'Hozir band' : "Hozir bo'sh" }}</span>
            </div>
            <div class="muted" style="margin:6px 0">
                @if ($rm->current)
                    {{ $rm->current->group_name }} · {{ Fmt::time($rm->current->planned_start_at) }}–{{ Fmt::time($rm->current->planned_end_at) }}
                @elseif ($rm->next)
                    Keyingi: {{ $rm->next->group_name }} · {{ Fmt::time($rm->next->planned_start_at) }}
                @else
                    Bugun boshqa dars yo'q
                @endif
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <span class="badge plain"><x-icon name="calendar" size="13" /> Bugun: {{ $rm->todayCount }} dars</span>
                <span class="badge plain">Haftada {{ $rm->weekSlots }} slot</span>
                @if ($rm->capacity)<span class="badge plain"><x-icon name="users" size="13" /> {{ $rm->capacity }}</span>@endif
            </div>
            <div class="kpi-foot">Jadvalni ochish <x-icon name="arrow-right" size="14" /></div>
        </a>
    @endforeach
</div>
@endif
@endsection
