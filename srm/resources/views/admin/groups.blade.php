@extends('layouts.app')
@section('title', 'Guruhlar — BiligAI')
@section('crumb', 'Guruhlar')
@section('content')
<div class="page-head">
    <div>
        <h1>Guruhlar</h1>
        <p class="sub">O'quv guruhlari, o'qituvchilar va dars jadvallarini boshqarish</p>
    </div>
    <span class="badge brand plain">{{ $groups->count() }} ta guruh</span>
</div>

<div class="card">
    <div class="card-head">
        <h2><x-icon name="plus" size="18" /> Yangi guruh yaratish</h2>
    </div>
    <form method="post" action="/admin/groups" class="grid g4" style="align-items:end">
        @csrf
        <label>Guruh nomi<input name="name" value="{{ old('name') }}" placeholder="Masalan: Matematika-101" required></label>
        <label>Fan
            <select name="subject_id" required>
                <option value="">Tanlang…</option>
                @foreach ($subjects as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
        </label>
        <label>O'qituvchi
            <select name="teacher_id" required>
                <option value="">Tanlang…</option>
                @foreach ($teachers as $s)<option value="{{ $s->id }}">{{ $s->full_name }}</option>@endforeach
            </select>
        </label>
        <label>Xona (ixtiyoriy)
            <select name="room_id">
                <option value="">—</option>
                @foreach ($rooms as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
        </label>
        <div style="grid-column:1/-1;border-top:1px solid var(--line);padding-top:12px">
            <div style="font-weight:700;margin-bottom:8px">Dars kunlari va vaqti <span class="muted" style="font-weight:500">(ixtiyoriy — keyin ham qo'shish mumkin)</span></div>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px">
                @foreach ([1 => 'Du', 2 => 'Se', 3 => 'Cho', 4 => 'Pa', 5 => 'Ju', 6 => 'Sha', 7 => 'Ya'] as $k => $v)
                    <label class="filter-pill" style="cursor:pointer;display:inline-flex;gap:6px;align-items:center;margin:0">
                        <input type="checkbox" name="days[]" value="{{ $k }}" style="width:auto;margin:0" @checked(in_array($k, (array) old('days', [])))> {{ $v }}
                    </label>
                @endforeach
            </div>
            <div class="grid g4" style="align-items:end">
                <label>Boshlanish<input type="time" name="start_time" value="{{ old('start_time', '09:00') }}"></label>
                <label>Tugash<input type="time" name="end_time" value="{{ old('end_time', '10:30') }}"></label>
                <label>Boshlanish sanasi<input type="date" name="valid_from" value="{{ old('valid_from', now()->format('Y-m-d')) }}"></label>
                <label>Necha haftaga darslar yaratilsin<input type="number" name="weeks" min="1" max="16" value="{{ old('weeks', 4) }}"></label>
            </div>
        </div>
        <div>
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Yaratish</button>
        </div>
    </form>
</div>

<div class="card flush">
    @if ($groups->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="layers" size="22" /></div>
            <div><b>Hali guruhlar yaratilmagan</b></div>
            <div class="muted">Yuqoridagi forma orqali birinchi guruhni yarating.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Guruh</th>
                        <th>Fan</th>
                        <th>O'qituvchi</th>
                        <th>O'quvchilar</th>
                        <th style="text-align:right"></th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($groups as $g)
                    <tr>
                        <td><b>{{ $g->name }}</b></td>
                        <td><span class="badge blue plain">{{ $g->subject }}</span></td>
                        <td>{{ $g->teacher }}</td>
                        <td><span class="badge plain"><x-icon name="users" size="13" /> {{ $g->students }} ta</span></td>
                        <td style="text-align:right">
                            <a class="btn ghost sm" href="/admin/groups/{{ $g->id }}">
                                Boshqarish <x-icon name="arrow-right" size="14" />
                            </a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
