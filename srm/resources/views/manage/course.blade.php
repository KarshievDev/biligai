@extends('layouts.app')
@section('title', $c->title.' — BiligAI')
@section('crumb', 'Kurs')
@section('content')
@use('App\Services\CourseService')
<div class="page-head">
    <div>
        <h1>{{ $c->title }}</h1>
        <p class="sub"><a href="/manage/courses">← Barcha kurslar</a></p>
    </div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        @if ($c->status === 'PUBLISHED')<span class="badge green plain">Nashr etilgan</span>
        @elseif ($c->status === 'HIDDEN')<span class="badge plain">Yashirin</span>
        @else<span class="badge blue plain">Qoralama</span>@endif
        @if ($c->status !== 'PUBLISHED')
            <form method="post" action="/manage/courses/{{ $c->id }}/status">@csrf<input type="hidden" name="status" value="PUBLISHED"><button class="btn" type="submit">Nashr qilish</button></form>
        @else
            <form method="post" action="/manage/courses/{{ $c->id }}/status">@csrf<input type="hidden" name="status" value="HIDDEN"><button class="btn ghost" type="submit">Yashirish</button></form>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-head"><h2>Kurs ma'lumotlari va narxi</h2></div>
    <form method="post" action="/manage/courses/{{ $c->id }}" class="grid g4" style="align-items:end">
        @csrf
        <label>Nomi<input name="title" value="{{ old('title', $c->title) }}" required maxlength="255"></label>
        <label>Yo'nalish
            <select name="category_id">
                <option value="">— tanlanmagan —</option>
                @foreach ($categories as $cat)<option value="{{ $cat['id'] }}" @selected(old('category_id', $c->category_id) == $cat['id'])>{{ $cat['name'] }}</option>@endforeach
            </select>
        </label>
        <label>Kurs darajasi
            <select name="level">
                @foreach (CourseService::LEVEL_LABELS as $k => $v)<option value="{{ $k }}" @selected(old('level', $c->level) === $k)>{{ $v }}</option>@endforeach
            </select>
        </label>
        <label>Narx turi
            <select name="pricing">
                <option value="free" @selected(old('pricing', $c->price > 0 ? 'paid' : 'free') === 'free')>Bepul</option>
                <option value="paid" @selected(old('pricing', $c->price > 0 ? 'paid' : 'free') === 'paid')>Pullik</option>
            </select>
        </label>
        <label>Narx (so'm)<input name="price" value="{{ old('price', $c->price ?: '') }}" inputmode="numeric"></label>
        <label>O'tish bali (%)<input type="number" name="pass_percent" value="{{ old('pass_percent', $c->pass_percent) }}" min="10" max="100" required></label>
        <label style="grid-column:span 2">Qisqa tavsif<input name="summary" value="{{ old('summary', $c->summary) }}" maxlength="500"></label>
        <label style="grid-column:1/-1">To'liq tavsif<textarea name="description" rows="4" maxlength="20000">{{ old('description', $c->description) }}</textarea></label>
        <div><button class="btn" type="submit">Saqlash</button></div>
    </form>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="book" size="18" /> Darslar ({{ count($lessons) }})</h2></div>
    @if (count($lessons))
    <div class="table-wrap">
        <table>
            <thead><tr><th>#</th><th>Dars</th><th>Daraja</th><th>Topshiriq</th><th></th></tr></thead>
            <tbody>
            @foreach ($lessons as $l)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td><b>{{ $l->title }}</b>@if ($l->is_preview) <span class="badge blue plain">Ochiq namuna</span>@endif</td>
                    <td>{{ CourseService::LEVEL_LABELS[$l->level] ?? $l->level }}</td>
                    <td class="num">{{ $l->tasks }}</td>
                    <td style="display:flex;gap:6px;justify-content:flex-end">
                        <form method="post" action="/manage/lessons/{{ $l->id }}/move">@csrf<input type="hidden" name="dir" value="up"><button class="btn ghost" title="Yuqoriga" @disabled($loop->first)>↑</button></form>
                        <form method="post" action="/manage/lessons/{{ $l->id }}/move">@csrf<input type="hidden" name="dir" value="down"><button class="btn ghost" title="Pastga" @disabled($loop->last)>↓</button></form>
                        <a class="btn ghost" href="/manage/lessons/{{ $l->id }}">Ochish</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <form method="post" action="/manage/courses/{{ $c->id }}/lessons" class="grid g4" style="align-items:end;margin-top:12px">
        @csrf
        <label>Yangi dars nomi<input name="title" required maxlength="255"></label>
        <label>Daraja
            <select name="level">@foreach (CourseService::LEVEL_LABELS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        </label>
        <label>Video havola (ixtiyoriy)<input name="video_url" placeholder="https://…"></label>
        <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_preview" value="1" style="width:auto"> Ochiq namuna (ro'yxatdan oldin ko'rinadi)</label>
        <label style="grid-column:1/-1">Dars matni<textarea name="content" rows="5" placeholder="Darslik matni…"></textarea></label>
        <div><button class="btn" type="submit"><x-icon name="plus" size="16" />Dars qo'shish</button></div>
    </form>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="award" size="18" /> Daraja aniqlash testi ({{ count($placement) }} savol)</h2></div>
    <p class="muted">Foydalanuvchi kursga yozilgach shu test orqali darajasi aniqlanadi: &lt;40% — Boshlang'ich, 40–74% — O'rta, 75%+ — Yuqori. Test bo'lmasa daraja o'zi tanlanadi.</p>
    @foreach ($placement as $q)
        <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-top:1px solid var(--line, #e5e7eb)">
            <div><span class="badge plain">{{ ['', 'Boshl.', "O'rta", 'Yuqori'][$q->level] }}</span> {{ $q->question }}
                <div class="muted">@foreach ($q->options as $i => $o){{ ['A','B','C','D','E','F'][$i] }}) {{ $o }}@if ($i === (int) $q->correct_index) ✔@endif &nbsp; @endforeach</div></div>
            <form method="post" action="/manage/courses/{{ $c->id }}/placement/{{ $q->id }}/delete">@csrf<button class="btn ghost" onclick="return confirm('O‘chirilsinmi?')">✕</button></form>
        </div>
    @endforeach
    <form method="post" action="/manage/courses/{{ $c->id }}/placement" style="margin-top:12px">
        @csrf
        <label>Savollar darajasi
            <select name="level" style="max-width:220px"><option value="1">Boshlang'ich</option><option value="2">O'rta</option><option value="3">Yuqori</option></select>
        </label>
        <label>Savollar (format: <code>1. Savol</code> / <code>A) variant</code> / <code>Javob: B</code>)
            <textarea name="raw" rows="6" required placeholder="1. She ___ a student.&#10;A) am&#10;B) is&#10;C) are&#10;Javob: B"></textarea></label>
        <button class="btn" type="submit">Savollarni yuklash</button>
    </form>
</div>

<div class="card flush">
    <div class="card-head" style="padding:16px 16px 0"><h2>O'quvchilar ({{ count($students) }})</h2></div>
    @if (!count($students))
        <div class="empty"><div class="muted">Hali hech kim yozilmagan.</div></div>
    @else
        <div class="table-wrap"><table>
            <thead><tr><th>Ism</th><th>Daraja</th><th>Progress</th><th>To'lagan</th><th>Holat</th></tr></thead>
            <tbody>@foreach ($students as $s)
                <tr><td>{{ $s->full_name }}</td><td>{{ $s->level ? (CourseService::LEVEL_LABELS[$s->level] ?? $s->level) : '—' }}</td>
                    <td class="num">{{ $s->done }} / {{ $s->total }}</td>
                    <td class="num">{{ $s->paid_amount ? number_format($s->paid_amount, 0, '.', ' ').' so\'m' : 'Bepul' }}</td>
                    <td>{{ $s->status === 'COMPLETED' ? 'Tugatgan' : 'Davom etmoqda' }}</td></tr>
            @endforeach</tbody>
        </table></div>
    @endif
</div>

<form method="post" action="/manage/courses/{{ $c->id }}/delete" onsubmit="return confirm('Kurs o‘chirilsinmi?')" style="margin-top:12px">
    @csrf<button class="btn ghost" type="submit">Kursni o'chirish</button>
</form>
@endsection
