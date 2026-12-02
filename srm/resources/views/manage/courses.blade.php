@extends('layouts.app')
@section('title', 'Kurslar — BiligAI')
@section('crumb', 'Kurslar')
@section('content')
@use('App\Services\CourseService')
<div class="page-head">
    <div>
        <h1>Kurslar</h1>
        <p class="sub">Mobil ilovadagi ochiq katalogda sotiladigan yoki bepul tarqatiladigan kurslaringiz</p>
    </div>
    <span class="badge brand plain">{{ count($courses) }} ta kurs</span>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="plus" size="18" /> Yangi kurs</h2></div>
    <form method="post" action="/manage/courses" class="grid g4" style="align-items:end">
        @csrf
        <label>Nomi<input name="title" value="{{ old('title') }}" placeholder="Masalan: Ingliz tili A1–B1" required maxlength="255"></label>
        <label>Yo'nalish
            <select name="category_id">
                <option value="">— tanlanmagan —</option>
                @foreach ($categories as $cat)<option value="{{ $cat['id'] }}" @selected(old('category_id') == $cat['id'])>{{ $cat['name'] }}</option>@endforeach
            </select>
        </label>
        <label>Kurs darajasi
            <select name="level">
                @foreach (CourseService::LEVEL_LABELS as $k => $v)<option value="{{ $k }}" @selected(old('level', 'ALL') === $k)>{{ $v }}</option>@endforeach
            </select>
        </label>
        <label>Narx turi
            <select name="pricing" id="pricing">
                <option value="free" @selected(old('pricing', 'free') === 'free')>Bepul</option>
                <option value="paid" @selected(old('pricing') === 'paid')>Pullik</option>
            </select>
        </label>
        <label>Narx (so'm)<input name="price" value="{{ old('price') }}" inputmode="numeric" placeholder="Masalan: 199000"></label>
        <label>O'tish bali (%)<input type="number" name="pass_percent" value="{{ old('pass_percent', 60) }}" min="10" max="100" required></label>
        <label style="grid-column:span 2">Qisqa tavsif<input name="summary" value="{{ old('summary') }}" maxlength="500" placeholder="Kurs nima haqida? (1–2 gap)"></label>
        <div><button class="btn" type="submit"><x-icon name="plus" size="16" />Yaratish</button></div>
    </form>
</div>

<div class="card flush">
    @if (!count($courses))
        <div class="empty">
            <div class="empty-ico"><x-icon name="book" size="22" /></div>
            <div><b>Hali kurslar yo'q</b></div>
            <div class="muted">Yuqoridagi forma orqali birinchi kursni yarating, so'ng darslar va topshiriqlar qo'shing.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Kurs</th><th>Yo'nalish</th><th>Narx</th><th>Darslar</th><th>O'quvchilar</th><th>Holat</th><th></th></tr></thead>
                <tbody>
                @foreach ($courses as $c)
                    <tr>
                        <td><b>{{ $c->title }}</b><div class="muted">{{ CourseService::LEVEL_LABELS[$c->level] ?? $c->level }}</div></td>
                        <td>{{ $c->category_name ?: '—' }}</td>
                        <td class="num">@if ($c->price > 0){{ number_format($c->price, 0, '.', ' ') }} so'm @else<span class="badge green plain">Bepul</span>@endif</td>
                        <td class="num">{{ $c->lessons_count }}</td>
                        <td class="num">{{ $c->students_count }}</td>
                        <td>
                            @if ($c->status === 'PUBLISHED')<span class="badge green plain">Nashr etilgan</span>
                            @elseif ($c->status === 'HIDDEN')<span class="badge plain">Yashirin</span>
                            @else<span class="badge blue plain">Qoralama</span>@endif
                        </td>
                        <td><a class="btn ghost" href="/manage/courses/{{ $c->id }}">Boshqarish</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
