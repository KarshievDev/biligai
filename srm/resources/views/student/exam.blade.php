@extends('layouts.app')
@section('title', $exam->title.' — Imtihon')
@section('crumb', 'Imtihon: '.$exam->title)
@section('content')
@php
    $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
    $totalQ = count($questions);
    $answeredCount = count($answers);
@endphp

<div class="exam-bar">
    <div style="min-width:200px">
        <div style="font-size:18px;font-weight:800;line-height:1.25">{{ $exam->title }}</div>
        <div class="muted" style="font-size:12.5px;margin-top:2px">
            {{ $exam->subject }} · {{ $totalQ }} ta savol · <span id="saved">Javoblar avtomatik saqlanadi</span>
        </div>
    </div>
    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
        <div style="min-width:140px">
            <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700;margin-bottom:4px">
                <span class="muted">Jarayon</span>
                <span class="num" id="progressTxt">{{ $answeredCount }} / {{ $totalQ }}</span>
            </div>
            <div class="bar green" style="width:140px"><i id="progressBar" style="width:{{ $totalQ ? round($answeredCount / $totalQ * 100) : 0 }}%"></i></div>
        </div>
        <span class="badge amber num" style="font-size:15px;padding:7px 13px" id="timer">--:--:--</span>
    </div>
</div>

<form method="post" action="/student/exams/{{ $exam->id }}/submit" id="examForm">
    @csrf
    <div class="exam-layout">
        <div>
            @foreach ($questions as $q)
                @php $hasAns = isset($answers[$q['id']]); @endphp
                <div class="exam-q-card {{ $hasAns ? 'answered' : '' }}" id="q-{{ $q['id'] }}" data-qid="{{ $q['id'] }}">
                    <div class="exam-q-head">
                        <span class="exam-q-num">{{ $q['no'] }}-savol</span>
                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                            @if (!empty($q['topic']))
                                <span class="badge plain">{{ $q['topic'] }}</span>
                            @endif
                            <span class="badge {{ $hasAns ? 'green' : 'plain' }}" data-q-state="{{ $q['id'] }}">
                                {{ $hasAns ? 'Belgilandi' : 'Javob tanlanmagan' }}
                            </span>
                        </div>
                    </div>
                    <div class="exam-q-text">{{ $q['text'] }}</div>
                    <div class="exam-opts">
                        @foreach ($q['options'] as $i => $o)
                            <label class="exam-opt">
                                <input type="radio" name="q{{ $q['id'] }}" value="{{ $i }}" data-q="{{ $q['id'] }}" @checked(($answers[$q['id']] ?? -1) === $i)>
                                <span class="exam-opt-letter">{{ $letters[$i] ?? ($i + 1) }}</span>
                                <span class="exam-opt-text">{{ $o }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:30px">
                <div class="muted" style="font-size:13.5px" id="bottomHint">
                    Barcha javoblarni tekshirib, yakunlash tugmasini bosing.
                </div>
                <button class="btn lg" type="submit" id="submitBtnMain"><x-icon name="check" size="17" /> Imtihonni yakunlash</button>
            </div>
        </div>

        <aside class="exam-nav-card">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <b style="font-size:14px">Savollar xaritasi</b>
                <span class="badge plain num" id="navSummary">{{ $answeredCount }}/{{ $totalQ }}</span>
            </div>
            <div class="exam-nav-grid" id="examNavGrid">
                @foreach ($questions as $q)
                    <a href="#q-{{ $q['id'] }}" class="exam-nav-btn {{ isset($answers[$q['id']]) ? 'done' : '' }}" data-nav-q="{{ $q['id'] }}">{{ $q['no'] }}</a>
                @endforeach
            </div>
            <button class="btn" type="submit" style="width:100%" id="submitBtnSide"><x-icon name="check" size="16" /> Yakunlash</button>
            <p class="muted" style="font-size:12px;margin:10px 0 0;line-height:1.45">
                Raqam ustiga bosib istalgan savolga tez o'tishingiz mumkin. Vaqt tugasa test avtomatik topshiriladi.
            </p>
        </aside>
    </div>
</form>
@endsection
@push('scripts')
<script>
(function(){
  // Vaqt serverniki: klient soatiga ishonmaymiz, faqat farqni hisoblaymiz
  const deadline = {{ $deadlineMs }};
  const offset = {{ $serverNowMs }} - Date.now();
  const totalQ = {{ $totalQ }};
  const timer = document.getElementById('timer');
  const form = document.getElementById('examForm');
  const saved = document.getElementById('saved');
  const progressTxt = document.getElementById('progressTxt');
  const progressBar = document.getElementById('progressBar');
  const navSummary = document.getElementById('navSummary');
  const csrf = document.querySelector('input[name=_token]').value;
  let submitted = false;
  let forceTimeoutSubmit = false;

  function updateCounts() {
    const done = document.querySelectorAll('.exam-nav-btn.done').length;
    const pct = totalQ > 0 ? Math.round(done / totalQ * 100) : 0;
    if (progressTxt) progressTxt.textContent = done + ' / ' + totalQ;
    if (progressBar) progressBar.style.width = pct + '%';
    if (navSummary) navSummary.textContent = done + '/' + totalQ;
  }

  function tick(){
    const left = Math.max(0, deadline - (Date.now() + offset));
    const s = Math.floor(left / 1000);
    timer.textContent = String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    if (s <= 300) {
      timer.classList.remove('amber');
      timer.classList.add('red');
    }
    if (left <= 0 && !submitted) {
      submitted = true;
      forceTimeoutSubmit = true;
      form.submit();
    }
  }
  tick();
  setInterval(tick, 1000);

  form.addEventListener('submit', (e) => {
    if (forceTimeoutSubmit) return;
    const done = document.querySelectorAll('.exam-nav-btn.done').length;
    const leftCount = totalQ - done;
    const msg = leftCount > 0
      ? "Hali " + leftCount + " ta savolga javob belgilanmagan. Baribir imtihonni yakunlaysizmi?"
      : "Barcha savollar belgilandi. Imtihonni yakunlaysizmi? Keyin o'zgartirib bo'lmaydi.";
    if (!confirm(msg)) {
      e.preventDefault();
      return;
    }
    submitted = true;
  });

  form.addEventListener('change', async (e) => {
    const el = e.target;
    if (!el.dataset.q) return;
    const qid = el.dataset.q;

    // UI darhol yangilanadi
    document.getElementById('q-' + qid)?.classList.add('answered');
    document.querySelector('[data-nav-q="' + qid + '"]')?.classList.add('done');
    const st = document.querySelector('[data-q-state="' + qid + '"]');
    if (st) {
      st.className = 'badge green';
      st.textContent = 'Belgilandi';
    }
    updateCounts();

    saved.textContent = 'Saqlanmoqda…';
    try {
      const res = await fetch('/student/exams/{{ $exam->id }}/answer', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
        body: JSON.stringify({question_id: Number(qid), choice: Number(el.value)})
      });
      saved.textContent = res.ok ? 'Saqlandi ✓' : "Saqlanmadi — vaqt tugagan bo'lishi mumkin";
    } catch (_) {
      saved.textContent = "Aloqa yo'q — qayta urinib ko'ring";
    }
  });
})();
</script>
@endpush
