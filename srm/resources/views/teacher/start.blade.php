@extends('layouts.app')
@section('title', 'Darsni boshlash — ' . $group->name)
@section('crumb', 'Darsni boshlash')
@section('content')
@use('App\Support\Fmt')
<a class="back-link" href="/teacher"><x-icon name="arrow-left" size="15" /> Bugungi darslarga qaytish</a>
<div class="page-head">
    <div>
        <h1>{{ $group->name }}</h1>
        <p class="sub num">Rejadagi vaqt: {{ Fmt::time($lesson->planned_start_at) }} – {{ Fmt::time($lesson->planned_end_at) }}</p>
    </div>
    <span class="badge blue plain"><x-icon name="camera" size="14" /> Jonli tasdiqlash</span>
</div>

<div class="grid g2" style="grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start">
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="camera" size="18" /> Sinfxona suratini oling</h2>
            <span class="badge plain" id="camState">Kamera yoqilmoqda…</span>
        </div>
        <div id="err"></div>
        <div class="cam-stage">
            <video id="v" playsinline muted></video>
            <div class="cam-frame"></div>
            <div class="cam-badge"><span class="pulse-dot" id="camDot"></span> <span id="camLabel">JONLI KAMERA</span></div>
        </div>
        <div class="row" style="margin-top:16px">
            <button class="btn lg" id="shot" disabled style="flex:1">
                <x-icon name="camera" size="18" />
                <span id="shotText">Suratga olish va darsni boshlash</span>
            </button>
            <button class="btn ghost lg" id="retry" style="display:none">
                <x-icon name="refresh" size="17" />
                <span>Kamerani qayta yoqish</span>
            </button>
        </div>
    </div>

    <div class="card">
        <h2><x-icon name="shield" size="18" /> Xavfsizlik talablari</h2>
        <div class="step-list">
            <div class="step-item">
                <span class="step-num">1</span>
                <div>
                    <div style="font-weight:700;margin-bottom:2px">Faqat jonli kamera</div>
                    <div class="muted">Galereyadan eski rasm yuklash mumkin emas. Surat aynan hozir kameradan olinadi.</div>
                </div>
            </div>
            <div class="step-item">
                <span class="step-num">2</span>
                <div>
                    <div style="font-weight:700;margin-bottom:2px">Server belgisi (Watermark)</div>
                    <div class="muted">Surat serverda aniq vaqt va guruh nomi bilan muhrlanadi.</div>
                </div>
            </div>
            <div class="step-item">
                <span class="step-num">3</span>
                <div>
                    <div style="font-weight:700;margin-bottom:2px">QR kod ochiladi</div>
                    <div class="muted">Dars boshlangach, o'quvchilar skaner qilishi uchun 20 soniyalik QR kod paydo bo'ladi.</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
const LESSON = {{ (int) $lesson->id }};
const v = document.getElementById('v');
const shot = document.getElementById('shot');
const shotText = document.getElementById('shotText');
const retry = document.getElementById('retry');
const errBox = document.getElementById('err');
const camState = document.getElementById('camState');
const camDot = document.getElementById('camDot');
let stream = null, nonce = null, nonceAt = 0;

const showErr = (m) => errBox.innerHTML = m ? '<div class="flash err">' + App.esc(m) + '</div>' : '';

async function freshNonce() {
  const n = await App.api('/lessons/' + LESSON + '/capture-nonce', { method: 'POST' });
  nonce = n.nonce;
  nonceAt = Date.now();
}

function stop() {
  stream?.getTracks().forEach(t => t.stop());
  stream = null;
  shot.disabled = true;
}

async function startCam() {
  showErr('');
  camState.textContent = 'Kamera yoqilmoqda…';
  camDot.classList.add('off');
  if (!navigator.mediaDevices?.getUserMedia) {
    showErr("Brauzer kamerani qo'llab-quvvatlamaydi yoki sayt HTTPS emas.");
    camState.textContent = 'Mavjud emas';
    retry.style.display = '';
    return;
  }
  try {
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 } }, audio: false });
    v.srcObject = stream;
    await v.play();
    await freshNonce();
    shot.disabled = false;
    retry.style.display = 'none';
    camState.textContent = 'Tayyor';
    camState.className = 'badge green';
    camDot.classList.remove('off');
  } catch (e) {
    showErr(e.name === 'NotAllowedError' ? "Kameraga ruxsat berilmadi. Brauzer sozlamalaridan ruxsat bering." : e.message);
    camState.textContent = 'Xatolik';
    camState.className = 'badge red';
    retry.style.display = '';
  }
}

shot.onclick = async () => {
  if (Date.now() - nonceAt > 55000) {
    try { await freshNonce(); } catch (e) { showErr(e.message); }
    showErr('Vaqt tugadi, qayta bosing.');
    return;
  }
  shot.disabled = true;
  shotText.textContent = 'Yuklanmoqda…';
  showErr('');
  try {
    const c = document.createElement('canvas');
    c.width = v.videoWidth;
    c.height = v.videoHeight;
    c.getContext('2d').drawImage(v, 0, 0);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.85));
    if (!blob) throw new Error('Rasm olinmadi');
    const f = new FormData();
    f.append('photo', blob, 'start.jpg');
    f.append('captureNonce', nonce);
    f.append('clientMeta', JSON.stringify({ ua: navigator.userAgent, w: c.width, h: c.height, source: 'web-getUserMedia' }));
    const r = await App.api('/lessons/' + LESSON + '/sessions/start', { form: f });
    stop();
    location.href = '/teacher/sessions/' + r.sessionId;
  } catch (e) {
    showErr(e.message);
    try { await freshNonce(); } catch (_) {}
    shot.disabled = false;
    shotText.textContent = 'Suratga olish va darsni boshlash';
  }
};

retry.onclick = startCam;
window.addEventListener('beforeunload', stop);
startCam();
</script>
@endpush
