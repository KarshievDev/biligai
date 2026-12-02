@extends('layouts.app')
@section('title', $exam->title.' — BiligAI')
@section('crumb', 'Imtihon: '.$exam->title)
@section('content')
@use('App\Support\Fmt')
@php
    $ph = ['upcoming' => ['blue', 'Boshlanmagan'], 'open' => ['green', 'Davom etmoqda'], 'closed' => ['', 'Yakunlangan']][$phase];
    $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
    $done = collect($results)->where('status', 'SUBMITTED');
@endphp
<a class="back-link" href="/teacher/exams"><x-icon name="arrow-left" size="15" /> Imtihonlar</a>
<div class="page-head">
    <div>
        <h1>{{ $exam->title }}</h1>
        <p class="sub">{{ $exam->group_name }} · {{ Fmt::dt($exam->scheduled_at) }} · {{ $exam->duration_min }} daqiqa</p>
    </div>
    <div class="page-actions"><span class="badge {{ $ph[0] }}">{{ $ph[1] }}</span><span class="badge plain">{{ count($questions) }} ta savol</span></div>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head"><h2><x-icon name="plus" size="18" /> Savollarni yuklash</h2></div>
        <form method="post" action="/teacher/exams/{{ $exam->id }}/import" enctype="multipart/form-data" style="display:grid;gap:10px">
            @csrf
            <label>Savollar matni
                <textarea name="bulk" rows="10" placeholder="1. 2 + 2 nechiga teng?&#10;Mavzu: Arifmetika&#10;A) 3&#10;B) 4&#10;C) 5&#10;Javob: B&#10;&#10;2. Keyingi savol...">{{ old('bulk') }}</textarea>
            </label>
            <label>yoki .txt fayl<input type="file" name="file" accept=".txt,text/plain"></label>
            <p class="muted" style="margin:0;font-size:12.5px">Har bir savol bo'sh qator bilan ajratiladi. Ixtiyoriy "Mavzu: …" qatori, variantlar A), B), C)… tartibida, oxirida "Javob: B".</p>
            <button class="btn" type="submit"><x-icon name="check" size="16" />Yuklash</button>
        </form>
        <details style="margin-top:14px">
            <summary style="cursor:pointer;font-weight:600;color:var(--brand)">Bitta savol qo'shish</summary>
            <form method="post" action="/teacher/exams/{{ $exam->id }}/questions" style="display:grid;gap:8px;margin-top:10px">
                @csrf
                <label>Savol<input name="text" required></label>
                <label>Mavzu (ixtiyoriy)<input name="topic" placeholder="Masalan: Kvadrat tenglamalar"></label>
                @foreach (range(0, 3) as $i)
                    <label style="display:flex;gap:8px;align-items:center;font-weight:500">
                        <input type="radio" name="correct" value="{{ $i }}" style="width:auto" @checked($i === 0)> {{ $letters[$i] }}
                        <input name="options[]" placeholder="Variant {{ $letters[$i] }}" style="margin-top:0">
                    </label>
                @endforeach
                <p class="muted" style="margin:0;font-size:12.5px">To'g'ri javobni tanlang.</p>
                <button class="btn soft" type="submit">Qo'shish</button>
            </form>
        </details>
    </div>

    <div class="card">
        <div class="card-head"><h2>Natijalar</h2><span class="badge plain">{{ $done->count() }} / {{ count($results) }} topshirdi</span></div>
        @if ($done->isNotEmpty())
            <div class="muted" style="margin-bottom:8px">O'rtacha: <b>{{ round($done->avg('score'), 1) }}</b> / {{ (int) $exam->max_score }}</div>
        @endif
        <div class="table-wrap" style="max-height:340px;overflow:auto"><table>
            <thead><tr><th>O'quvchi</th><th>To'g'ri</th><th>Ball</th></tr></thead>
            <tbody>
            @foreach ($results as $r)
                <tr>
                    <td>{{ $r->full_name }}</td>
                    <td class="num">{{ $r->status === 'SUBMITTED' ? $r->correct_count.'/'.$r->total_count : '—' }}</td>
                    <td>@if ($r->status === 'SUBMITTED')<b>{{ $r->score + 0 }}</b>@elseif ($r->status)<span class="badge amber">Yechmoqda</span>@else<span class="muted">Topshirmagan</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><b>Savollar ({{ count($questions) }})</b></div>
    @forelse ($questions as $q)
        <div style="padding:14px 20px;border-bottom:1px solid var(--line-soft);display:flex;gap:12px;justify-content:space-between">
            <div>
                <div style="font-weight:600">{{ $q->order_no }}. {{ $q->text }}@if (!empty($q->topic)) <span class="badge plain" style="margin-left:6px;font-weight:500">{{ $q->topic }}</span>@endif</div>
                <div style="margin-top:6px;display:grid;gap:2px;font-size:14px">
                    @foreach ($q->options as $i => $o)
                        <div style="{{ $i === (int) $q->correct_index ? 'color:var(--brand);font-weight:700' : 'color:var(--text-2)' }}">{{ $letters[$i] }}) {{ $o }}{{ $i === (int) $q->correct_index ? ' ✓' : '' }}</div>
                    @endforeach
                </div>
            </div>
            <form method="post" action="/teacher/exams/{{ $exam->id }}/questions/{{ $q->id }}/delete" onsubmit="return confirm('Savol o\'chirilsinmi?')">
                @csrf<button class="btn danger-soft sm" type="submit">O'chirish</button>
            </form>
        </div>
    @empty
        <div class="empty"><div class="muted">Hali savollar yuklanmagan</div></div>
    @endforelse
</div>
@endsection
