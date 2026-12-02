@extends('layouts.app')
@section('title', $student->full_name.' — O\'quvchi profili')
@section('crumb', $student->full_name)
@section('content')
@php
    $parts = preg_split('/\s+/u', trim((string) $student->full_name)) ?: ['O'];
    $ini = mb_strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    $rel = ['FATHER' => 'Ota', 'MOTHER' => 'Ona', 'GUARDIAN' => 'Vasiy', 'OTHER' => 'Boshqa'];
@endphp
<a class="back-link" href="{{ $backUrl }}"><x-icon name="arrow-left" size="15" /> Orqaga</a>

<div class="page-head">
    <div style="display:flex;gap:14px;align-items:center">
        <div class="avatar" style="width:52px;height:52px;font-size:18px">{{ $ini }}</div>
        <div>
            <h1>{{ $student->full_name }}</h1>
            <p class="sub">O'quvchi profili · {{ $student->phone }}@if ($student->student_code) · #{{ $student->student_code }}@endif</p>
        </div>
    </div>
</div>

@php
    $prefix = auth()->user()->role === 'TEACHER' ? '/teacher/students/'.$student->id.'/exams' : '/admin/students/'.$student->id.'/exams';
@endphp
@include('student._analytics', ['a' => $analytics, 'examUrlPrefix' => $prefix])

<div class="grid g2">
    <div class="card">
        <div class="card-head"><h2><x-icon name="layers" size="18" /> Guruhlar</h2></div>
        @forelse ($groups as $g)
            <div style="padding:9px 0;border-top:1px solid var(--line-soft)">
                <b>{{ $g->name }}</b> <span class="muted">· {{ $g->subject }}</span>
                <div class="muted" style="font-size:13px">{{ $g->teacher }}{{ $g->room ? ' · '.$g->room : '' }}</div>
            </div>
        @empty
            <p class="muted">Guruhga biriktirilmagan.</p>
        @endforelse
    </div>
    <div class="card">
        <div class="card-head"><h2><x-icon name="users" size="18" /> Ota-ona bog'lanishi</h2></div>
        @forelse ($parents as $p)
            <div style="padding:9px 0;border-top:1px solid var(--line-soft)">
                <b>{{ $p->full_name }}</b> <span class="muted">({{ $rel[$p->relation] ?? $p->relation }})</span>
            </div>
        @empty
            <p class="muted">Bog'langan ota-ona yo'q.</p>
        @endforelse
    </div>
</div>
@endsection
