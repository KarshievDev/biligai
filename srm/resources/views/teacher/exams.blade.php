@extends('layouts.app')
@section('title', 'Imtihonlar — BiligAI')
@section('crumb', 'Imtihonlar')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>Imtihonlar</h1>
        <p class="sub">Guruhlaringiz imtihonlari: savollarni yuklang, natijalarni ko'ring</p>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="plus" size="18" /> Yangi imtihon</h2></div>
    <form method="post" action="/teacher/exams" class="grid g4" style="align-items:end">
        @csrf
        <label>Guruh<select name="group_id" required>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></label>
        <label>Nomi<input name="title" required placeholder="Masalan: 3-nazorat"></label>
        <label>Boshlanish (markaz vaqti)<input type="datetime-local" name="scheduled_at" required></label>
        <label>Davomiyligi (daqiqa)<input type="number" name="duration_min" value="120" min="10" max="600" required></label>
        <label style="grid-column:1/-1">Mavzular (ixtiyoriy)<input name="topics"></label>
        <div><button class="btn" type="submit">Yaratish</button></div>
    </form>
</div>

<div class="card flush">
    @if ($exams->isEmpty())
        <div class="empty"><div class="muted">Imtihonlar yo'q</div></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Imtihon</th><th>Guruh</th><th>Vaqt</th><th>Savollar</th><th>Topshirdi</th><th></th></tr></thead>
        <tbody>
        @foreach ($exams as $e)
            <tr>
                <td><b>{{ $e->title }}</b><div class="muted" style="font-size:12px">{{ $e->subject }} · {{ $e->duration_min }} daq</div></td>
                <td>{{ $e->group_name }}</td>
                <td class="num" style="white-space:nowrap">{{ Fmt::dt($e->scheduled_at) }}</td>
                <td><span class="badge {{ $e->qcount ? 'green' : 'red' }}">{{ $e->qcount ?: 'Yuklanmagan' }}</span></td>
                <td class="num">{{ $e->done }} / {{ $e->members }}</td>
                <td style="text-align:right"><a class="btn ghost sm" href="/teacher/exams/{{ $e->id }}">Ochish <x-icon name="arrow-right" size="14" /></a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
