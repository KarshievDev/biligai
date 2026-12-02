@extends('layouts.app')
@section('title', 'Imtihonlar — BiligAI')
@section('crumb', 'Imtihonlar')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>Imtihonlar</h1>
        <p class="sub">Guruhlar uchun rejalashtirilgan imtihon va nazorat ishlari</p>
    </div>
    <span class="badge brand plain">{{ $exams->count() }} ta imtihon</span>
</div>

<div class="card">
    <div class="card-head">
        <h2><x-icon name="plus" size="18" /> Yangi imtihon rejalashtirish</h2>
    </div>
    <form method="post" action="/admin/exams" class="grid g4" style="align-items:end">
        @csrf
        <label>Guruh
            <select name="group_id" required>
                <option value="">Tanlang…</option>
                @foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
            </select>
        </label>
        <label>Nomi<input name="title" placeholder="Masalan: 1-chorak nazorat" required></label>
        <label>Sana va vaqt<input type="datetime-local" name="scheduled_at" required></label>
        <label>Davomiyligi (daq.)<input type="number" name="duration_min" value="60" min="10" required></label>
        <label style="grid-column:1/-2">Mavzular (ixtiyoriy)<input name="topics" placeholder="Takrorlanadigan mavzular ro'yxati"></label>
        <div>
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button>
        </div>
    </form>
</div>

<div class="card flush">
    @if ($exams->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="award" size="22" /></div>
            <div><b>Hali imtihonlar yo'q</b></div>
            <div class="muted">Yuqoridagi forma yordamida yangi imtihon qo'shing.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Imtihon nomi</th>
                        <th>Guruh</th>
                        <th>Sana va vaqt</th>
                        <th>Davomiyligi</th>
                        <th>Mavzular</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($exams as $e)
                    <tr>
                        <td><b>{{ $e->title }}</b></td>
                        <td><span class="badge blue plain">{{ $e->group_name }}</span></td>
                        <td class="num">{{ Fmt::dt($e->scheduled_at) }}</td>
                        <td><span class="badge plain"><x-icon name="clock" size="13" /> {{ $e->duration_min }} daq.</span></td>
                        <td class="muted">{{ $e->topics ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
