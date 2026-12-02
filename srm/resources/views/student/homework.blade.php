@extends('layouts.app')
@section('title', 'Uyga vazifa — BiligAI')
@section('crumb', 'Uyga vazifa')
@section('content')
@use('App\Support\Fmt')
@php $now = \App\Support\DbUtil::nowStr(); @endphp
<div class="page-head">
    <div><h1>Uyga vazifa</h1><p class="sub">Vazifani matn ko'rinishida topshirasiz. Muddatdan keyin topshirib bo'lmaydi.</p></div>
</div>
@forelse ($items as $h)
    @php
        $late = $h->due_at < $now;
        $graded = $h->sub_status === 'GRADED';
        $canSubmit = !$late && !$graded;
    @endphp
    <div class="card" style="margin-bottom:14px">
        <div class="card-head">
            <div><h2 style="margin:0">{{ $h->title }}</h2><div class="muted" style="font-size:13px">{{ $h->group_name }} · muddat: {{ Fmt::dt($h->due_at) }} · max {{ $h->max_score + 0 }} ball</div></div>
            @if ($graded)<span class="badge green">Baholandi: {{ $h->score + 0 }} / {{ $h->max_score + 0 }}</span>
            @elseif ($h->sub_id)<span class="badge blue">Topshirilgan</span>
            @elseif ($late)<span class="badge red">Muddat tugagan</span>
            @else<span class="badge amber">Topshirilmagan</span>@endif
        </div>
        @if ($h->description)<p style="white-space:pre-line;margin:0 0 12px">{{ $h->description }}</p>@endif
        @if ($h->kind === 'FILE')<p class="muted" style="font-size:13px">Bu vazifa fayl talab qilishi mumkin: faylni mobil ilovada yuklang. Bu yerda izoh matnini topshirasiz.</p>@endif
        @if ($graded && $h->gr_comment)<p class="muted">O'qituvchi izohi: {{ $h->gr_comment }}</p>@endif
        @if ($canSubmit)
            <form method="post" action="/student/homework/{{ $h->id }}" style="display:grid;gap:10px">
                @csrf
                <textarea name="text" rows="4" maxlength="5000" placeholder="Javobingizni yozing…" required>{{ old('text', $h->sub_text) }}</textarea>
                <div><button class="btn" type="submit">{{ $h->sub_id ? 'Qayta topshirish' : 'Topshirish' }}</button></div>
            </form>
        @elseif ($h->sub_text)
            <div style="background:var(--bg);border:1px solid var(--line);border-radius:10px;padding:12px;white-space:pre-line">{{ $h->sub_text }}</div>
        @endif
    </div>
@empty
    <div class="card"><div class="empty"><div class="muted">Hozircha vazifalar yo'q</div></div></div>
@endforelse
@endsection
