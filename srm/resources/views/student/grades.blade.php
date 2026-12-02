@extends('layouts.app')
@section('title', 'Baho va davomat — BiligAI')
@section('crumb', 'Baho va davomat')
@section('content')
@use('App\Support\Fmt')
@php
    $kinds = ['ACTIVITY' => 'Faollik', 'HOMEWORK' => 'Uyga vazifa', 'EXAM' => 'Imtihon'];
    $attLbl = ['PRESENT' => ['green', 'Keldi'], 'LATE' => ['amber', 'Kechikdi'], 'ABSENT' => ['red', 'Kelmadi']];
    $c = $att['counts'];
@endphp
<div class="page-head">
    <div><h1>Baho va davomat</h1><p class="sub">O'qituvchilar qo'ygan baholar va darsga qatnashishingiz</p></div>
</div>

<div class="grid g4" style="margin-bottom:20px">
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">O'rtacha baho</span></div><div class="stat">{{ $g['avgPercent'] === null ? '—' : $g['avgPercent'].'%' }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Davomat</span></div><div class="stat">{{ $att['percent'] === null ? '—' : $att['percent'].'%' }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Kelmagan darslar</span></div><div class="stat">{{ $c['ABSENT'] ?? 0 }}</div></div>
    <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Kechikkan</span></div><div class="stat">{{ $c['LATE'] ?? 0 }}</div></div>
</div>

<div class="grid g2">
    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><b>Baholar</b></div>
        @if (empty($g['rows']))
            <div class="empty"><div class="muted">Hali baholar yo'q</div></div>
        @else
        <div class="table-wrap" style="max-height:480px;overflow:auto"><table>
            <thead><tr><th>Sana</th><th>Guruh</th><th>Tur</th><th>Ball</th></tr></thead>
            <tbody>
            @foreach ($g['rows'] as $r)
                @php $p = $r->max_score > 0 ? $r->score / $r->max_score * 100 : 0; @endphp
                <tr>
                    <td class="num" style="white-space:nowrap">{{ Fmt::date($r->graded_at) }}</td>
                    <td>{{ $r->group_name }}@if ($r->comment)<div class="muted" style="font-size:12px">{{ $r->comment }}</div>@endif</td>
                    <td>{{ $kinds[$r->kind] ?? $r->kind }}</td>
                    <td><span class="badge {{ $p >= 80 ? 'green' : ($p >= 55 ? 'amber' : 'red') }}">{{ $r->score + 0 }} / {{ $r->max_score + 0 }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><b>So'nggi darslar davomati</b></div>
        @if (empty($att['recent']))
            <div class="empty"><div class="muted">Davomat hali yozilmagan</div></div>
        @else
        <div class="table-wrap" style="max-height:480px;overflow:auto"><table>
            <thead><tr><th>Sana</th><th>Guruh</th><th>Holat</th></tr></thead>
            <tbody>
            @foreach ($att['recent'] as $a)
                <tr>
                    <td class="num" style="white-space:nowrap">{{ Fmt::dt($a->planned_start_at) }}</td>
                    <td>{{ $a->group_name }}</td>
                    <td><span class="badge {{ $attLbl[$a->status][0] ?? '' }}">{{ $attLbl[$a->status][1] ?? $a->status }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
</div>
@endsection
