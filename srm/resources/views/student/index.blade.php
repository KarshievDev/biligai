@extends('layouts.app')
@section('title', 'Imtihonlarim — BiligAI')
@section('crumb', 'Imtihonlarim')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>Imtihonlarim</h1>
        <p class="sub">Imtihon vaqti kelganda "Boshlash" tugmasi ochiladi. Vaqt server soati bo'yicha hisoblanadi.</p>
    </div>
</div>
<div class="card flush">
    @if (empty($exams))
        <div class="empty"><div class="muted">Hozircha imtihonlar yo'q</div></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Imtihon</th><th>Vaqt</th><th>Savollar</th><th>Natija</th><th></th></tr></thead>
        <tbody>
        @foreach ($exams as $e)
            <tr>
                <td><b>{{ $e->title }}</b><div class="muted" style="font-size:12px">{{ $e->subject }} · {{ $e->group_name }}</div></td>
                <td class="num" style="white-space:nowrap">{{ Fmt::dt($e->scheduled_at) }}<div class="muted" style="font-size:12px">{{ $e->duration_min }} daqiqa</div></td>
                <td class="num">{{ $e->questions }}</td>
                <td>
                    @if ($e->attempt_status === 'SUBMITTED')<b>{{ $e->score + 0 }}</b> / {{ (int) $e->max_score }} <span class="muted">({{ $e->correct_count }}/{{ $e->total_count }})</span>
                    @elseif ($e->attempt_status === 'IN_PROGRESS')<span class="badge amber">Yechilmoqda</span>
                    @elseif ($e->phase === 'closed')<span class="badge red">Topshirilmagan</span>
                    @else<span class="muted">—</span>@endif
                </td>
                <td style="text-align:right">
                    @if ($e->attempt_status === 'SUBMITTED')
                        <a class="btn ghost sm" href="/student/exams/{{ $e->id }}">Natija</a>
                    @elseif ($e->phase === 'open' && $e->questions > 0)
                        <a class="btn sm" href="/student/exams/{{ $e->id }}">{{ $e->attempt_status ? 'Davom ettirish' : 'Boshlash' }}</a>
                    @elseif ($e->phase === 'upcoming')
                        <span class="badge blue">Boshlanmagan</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
