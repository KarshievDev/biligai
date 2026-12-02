@extends('layouts.app')
@section('title', 'Guruhlarim — BiligAI')
@section('crumb', 'Guruhlarim')
@section('content')
<div class="page-head">
    <div>
        <h1>Guruhlarim</h1>
        <p class="sub">Siz biriktirilgan o'quv guruhlari, davomat, baholar va uyga vazifalar</p>
    </div>
    <span class="badge brand plain">{{ $groups->count() }} ta guruh</span>
</div>

@if ($groups->isEmpty())
    <div class="card empty">
        <div class="empty-ico"><x-icon name="layers" size="22" /></div>
        <div><b>Hali guruhlar yo'q</b></div>
        <div class="muted">Markaz administratori sizga guruh biriktirganda shu yerda ko'rinadi.</div>
    </div>
@else
    <div class="grid g3">
        @foreach ($groups as $g)
            <a href="/teacher/groups/{{ $g->id }}" class="kpi-card">
                <div>
                    <div class="kpi-top">
                        <span class="badge blue plain">{{ $g->subject }}</span>
                        <span class="kpi-ico" style="width:34px;height:34px"><x-icon name="layers" size="17" /></span>
                    </div>
                    <div style="font-size:18px;font-weight:800;letter-spacing:-0.015em;margin-bottom:4px">{{ $g->name }}</div>
                    <div class="muted">{{ $g->students }} nafar o'quvchi</div>
                </div>
                <div class="kpi-foot" style="margin-top:16px">
                    Guruhni ochish <x-icon name="arrow-right" size="14" />
                </div>
            </a>
        @endforeach
    </div>
@endif
@endsection
