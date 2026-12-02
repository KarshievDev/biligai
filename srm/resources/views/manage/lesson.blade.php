@extends('layouts.app')
@section('title', $l->title.' — BiligAI')
@section('crumb', 'Dars')
@section('content')
@use('App\Services\CourseService')
<div class="page-head">
    <div>
        <h1>{{ $l->title }}</h1>
        <p class="sub"><a href="/manage/courses/{{ $c->id }}">← {{ $c->title }}</a></p>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2>Dars mazmuni</h2></div>
    <form method="post" action="/manage/lessons/{{ $l->id }}" class="grid g4" style="align-items:end">
        @csrf
        <label>Nomi<input name="title" value="{{ old('title', $l->title) }}" required maxlength="255"></label>
        <label>Daraja
            <select name="level">@foreach (CourseService::LEVEL_LABELS as $k => $v)<option value="{{ $k }}" @selected(old('level', $l->level) === $k)>{{ $v }}</option>@endforeach</select>
        </label>
        <label>Video havola<input name="video_url" value="{{ old('video_url', $l->video_url) }}" placeholder="https://…"></label>
        <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_preview" value="1" style="width:auto" @checked(old('is_preview', $l->is_preview))> Ochiq namuna</label>
        <label style="grid-column:1/-1">Dars matni<textarea name="content" rows="10">{{ old('content', $l->content) }}</textarea></label>
        <div style="display:flex;gap:8px"><button class="btn" type="submit">Saqlash</button></div>
    </form>
    <form method="post" action="/manage/lessons/{{ $l->id }}/delete" onsubmit="return confirm('Dars o‘chirilsinmi?')" style="margin-top:8px">@csrf<button class="btn ghost" type="submit">Darsni o'chirish</button></form>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="clipboard" size="18" /> Topshiriqlar ({{ count($tasks) }})</h2></div>
    <p class="muted">O'quvchi keyingi darsga o'tishi uchun shu topshiriqlardan kamida {{ $c->pass_percent }}% olishi kerak. Test savollari avtomatik tekshiriladi; "Erkin javob" topshiriqlari to'ldirilsa yetarli. Topshiriq yo'q bo'lsa — dars o'qilgach ochiladi.</p>
    @foreach ($tasks as $t)
        <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-top:1px solid var(--line, #e5e7eb)">
            <div>
                <span class="badge plain">{{ $t->kind === 'QUIZ' ? 'Test' : 'Erkin javob' }}</span> {{ $t->prompt }}
                @if ($t->kind === 'QUIZ')<div class="muted">@foreach ($t->options as $i => $o){{ ['A','B','C','D','E','F'][$i] }}) {{ $o }}@if ($i === (int) $t->correct_index) ✔@endif &nbsp; @endforeach</div>@endif
            </div>
            <form method="post" action="/manage/lessons/{{ $l->id }}/tasks/{{ $t->id }}/delete">@csrf<button class="btn ghost" onclick="return confirm('O‘chirilsinmi?')">✕</button></form>
        </div>
    @endforeach

    <h3 style="margin-top:16px">Ommaviy yuklash (test)</h3>
    <form method="post" action="/manage/lessons/{{ $l->id }}/tasks/import">
        @csrf
        <label><textarea name="raw" rows="6" required placeholder="1. Savol matni&#10;A) variant&#10;B) variant&#10;Javob: B"></textarea></label>
        <button class="btn" type="submit">Yuklash</button>
    </form>

    <h3 style="margin-top:16px">Bitta topshiriq qo'shish</h3>
    <form method="post" action="/manage/lessons/{{ $l->id }}/tasks" class="grid g4" style="align-items:end">
        @csrf
        <label>Turi<select name="kind"><option value="QUIZ">Test</option><option value="TEXT">Erkin javob</option></select></label>
        <label style="grid-column:span 3">Savol / topshiriq matni<input name="prompt" required maxlength="5000"></label>
        @foreach (range(0, 3) as $i)
            <label>Variant {{ ['A','B','C','D'][$i] }}<input name="options[]" maxlength="500"></label>
        @endforeach
        <label>To'g'ri javob<select name="correct_index">@foreach (['A','B','C','D'] as $i => $L)<option value="{{ $i }}">{{ $L }}</option>@endforeach</select></label>
        <label style="grid-column:span 3">Izoh (to'g'ri javobdan keyin ko'rsatiladi)<input name="explanation" maxlength="2000"></label>
        <div><button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button></div>
    </form>
</div>
@endsection
