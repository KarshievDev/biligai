@extends('layouts.app')
@section('title', 'Natija — '.$exam->title)
@section('crumb', 'Imtihon natijasi')
@section('content')
@php
    $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
    $qs = $breakdown['questions'] ?? [];
    $wrongCount = count(array_filter($qs, fn ($q) => !$q->is_correct));
    $backUrl = $backUrl ?? '/student/exams';
    $backLabel = $backLabel ?? 'Imtihonlar';
    $profileUrl = $profileUrl ?? '/student/profile';
@endphp
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <a class="back-link" href="{{ $backUrl }}" style="margin:0"><x-icon name="arrow-left" size="15" /> {{ $backLabel }}</a>
    @if ($profileUrl)
        <a class="btn ghost sm" href="{{ $profileUrl }}"><x-icon name="award" size="15" /> Profil va reyting</a>
    @endif
</div>

<div class="grid g2" style="margin-bottom:20px">
    <div class="card" style="text-align:center;padding:32px;align-self:start">
        <div class="muted">{{ $exam->subject }} · {{ $exam->group_name }}</div>
        <h1 style="margin:6px 0 18px">{{ $exam->title }}</h1>
        <div class="stat" style="font-size:56px">{{ $attempt->score + 0 }}<span style="font-size:22px;color:var(--muted)"> / {{ (int) $exam->max_score }}</span></div>
        <p class="muted" style="margin-top:10px">To'g'ri javoblar: <b>{{ $attempt->correct_count }}</b> / {{ $attempt->total_count }}</p>
        <p class="muted" style="font-size:13px">Topshirilgan vaqt: {{ \App\Support\Fmt::dt($attempt->submitted_at) }}</p>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><x-icon name="clipboard" size="18" /> Mavzular bo'yicha natija</h2>
        </div>
        @if (!empty($breakdown['topics']))
            <div style="display:grid;gap:10px">
                @foreach ($breakdown['topics'] as $t)
                    @php $tone = $t->accuracy < 50 ? 'red' : ($t->accuracy < 70 ? 'amber' : 'green'); @endphp
                    <div style="padding:10px 12px;border:1px solid var(--line);border-radius:10px">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                            <div>
                                <b>{{ $t->topic }}</b>
                                <div class="muted" style="font-size:12.5px">{{ $t->correct }}/{{ $t->total }} to'g'ri @if ($t->wrong > 0)· {{ $t->wrong }} ta xato @endif</div>
                            </div>
                            <span class="badge {{ $tone }} num">{{ $t->accuracy }}%</span>
                        </div>
                        <div class="bar {{ $t->accuracy < 50 ? 'danger' : ($t->accuracy < 70 ? 'warn' : 'green') }}" style="margin-top:8px"><i style="width:{{ $t->accuracy }}%"></i></div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="muted">Mavzu bo'yicha ma'lumot yo'q.</p>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-head" style="flex-wrap:wrap;gap:10px">
        <h2><x-icon name="book" size="18" /> Savollar va javoblar ({{ count($qs) }})</h2>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            @if ($wrongCount > 0)
                <div class="filter-pills" id="qFilter">
                    <button type="button" class="filter-pill on" data-mode="all">Hammasi ({{ count($qs) }})</button>
                    <button type="button" class="filter-pill" data-mode="wrong">Faqat xatolar ({{ $wrongCount }})</button>
                </div>
            @else
                <span class="badge green">Barcha savollar to'g'ri</span>
            @endif
        </div>
    </div>

    @if (empty($qs))
        <div class="empty"><div class="muted">Savollar topilmadi</div></div>
    @else
        <div style="display:grid;gap:14px" id="qReviewList">
            @foreach ($qs as $q)
                <div class="q-review-item" data-ok="{{ $q->is_correct ? '1' : '0' }}" style="padding:16px;border:1px solid {{ $q->is_correct ? 'var(--line)' : 'rgba(239,68,68,.35)' }};border-radius:12px;background:var(--bg-subtle)">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                        <div style="font-weight:700;line-height:1.45">
                            {{ $q->order_no }}. {{ $q->text }}
                            @if ($q->topic)
                                <span class="badge plain" style="margin-left:6px;font-weight:500">{{ $q->topic }}</span>
                            @endif
                        </div>
                        @if ($q->is_correct)
                            <span class="badge green">To'g'ri</span>
                        @elseif ($q->choice === null)
                            <span class="badge red">Javob berilmagan</span>
                        @else
                            <span class="badge red">Xato</span>
                        @endif
                    </div>

                    <div style="display:grid;gap:6px">
                        @foreach ($q->options as $i => $opt)
                            @php
                                $isCorrectOpt = $i === $q->correct_index;
                                $isStudentOpt = $q->choice !== null && $i === $q->choice;
                                $bg = 'var(--card)';
                                $bd = 'var(--line)';
                                $clr = 'var(--text-2)';
                                if ($isCorrectOpt) {
                                    $bg = 'var(--green-bg)';
                                    $bd = 'var(--green-dot)';
                                    $clr = 'var(--green)';
                                } elseif ($isStudentOpt && !$q->is_correct) {
                                    $bg = 'var(--red-bg)';
                                    $bd = 'var(--red-dot)';
                                    $clr = 'var(--red)';
                                }
                            @endphp
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:9px 12px;border-radius:9px;border:1px solid {{ $bd }};background:{{ $bg }};color:{{ $clr }};font-weight:{{ ($isCorrectOpt || $isStudentOpt) ? '600' : '400' }}">
                                <span><b>{{ $letters[$i] ?? ($i + 1) }})</b> {{ $opt }}</span>
                                <span style="font-size:12px;white-space:nowrap">
                                    @if ($isCorrectOpt && $isStudentOpt)
                                        Sizning javobingiz ✓
                                    @elseif ($isCorrectOpt)
                                        To'g'ri javob ✓
                                    @elseif ($isStudentOpt)
                                        Sizning javobingiz ✗
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
@push('scripts')
<script>
(function(){
  const box = document.getElementById('qFilter');
  if (!box) return;
  box.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-mode]');
    if (!btn) return;
    box.querySelectorAll('[data-mode]').forEach((b) => b.classList.toggle('on', b === btn));
    const wrongOnly = btn.dataset.mode === 'wrong';
    document.querySelectorAll('#qReviewList .q-review-item').forEach((el) => {
      el.style.display = wrongOnly && el.dataset.ok === '1' ? 'none' : '';
    });
  });
})();
</script>
@endpush
