@extends('layouts.app')
@section('title', 'Jonli dars — BiligAI')
@section('crumb', 'Jonli dars monitori')
@section('content')
<a class="back-link" href="/teacher"><x-icon name="arrow-left" size="15" /> Bugungi darslarga qaytish</a>
<div class="page-head">
    <div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <h1>Jonli dars</h1>
            <span class="badge" id="liveBadge">Yuklanmoqda…</span>
        </div>
        <p class="sub" id="subLine">Ma'lumotlar yuklanmoqda…</p>
    </div>
    <div class="page-actions">
        <div class="session-timer" id="timerBox">
            <x-icon name="clock" size="16" />
            <span id="sub" class="num">--:--</span>
        </div>
        <button type="button" class="btn soft" id="projectorBtn" style="display:none">
            <x-icon name="maximize" size="16" />
            <span>Proyektor rejimi</span>
        </button>
    </div>
</div>

<div id="err"></div>

<div class="live">
    <div>
        <div class="card" id="qrCard" style="display:none;text-align:center">
            <div class="card-head" style="justify-content:center;margin-bottom:14px">
                <h2><x-icon name="qr-code" size="18" /> Skaner uchun QR kod</h2>
            </div>
            <div class="qr-box">
                <div id="qr"></div>
            </div>
            <div class="bar" id="qrBarWrap" style="margin-top:16px"><i id="qrbar" style="width:100%"></i></div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;font-size:13px">
                <span class="muted">Har 20 soniyada yangilanadi</span>
                <span class="badge brand plain num"><span id="qrleft">-</span> s</span>
            </div>
            <p class="muted" style="margin:10px 0 0;font-size:12.5px">Proyektor/ekranga chiqaring. Skrinshot tez eskiradi.</p>
        </div>

        <div class="card" id="ctl" style="display:none">
            <div class="card-head">
                <h2><x-icon name="shield" size="18" /> Dars boshqaruvi</h2>
            </div>
            <div style="display:grid;gap:10px">
                <button class="btn danger" id="end" type="button">
                    <x-icon name="lock" size="16" />
                    <span>Darsni yakunlash</span>
                </button>
                <button class="btn ghost" id="openAll" type="button">
                    <x-icon name="unlock" size="16" />
                    <span>Hammasini muddatidan oldin ochish</span>
                </button>
            </div>
        </div>
    </div>

    <div class="card flush">
        <div style="padding:18px 20px;border-bottom:1px solid var(--line)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px">
                <h2 id="title" style="margin:0"><x-icon name="users" size="18" /> O'quvchilar</h2>
                <div class="input-wrap has-left" style="margin-top:0;width:220px">
                    <span class="input-ico-left"><x-icon name="search" size="15" /></span>
                    <input type="text" id="stuSearch" placeholder="O'quvchini qidirish…">
                </div>
            </div>
            <div id="sumStats" style="display:flex;gap:8px;flex-wrap:wrap"></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>O'quvchi</th>
                        <th>Davomat</th>
                        <th>Telefon</th>
                        <th>Daraja</th>
                        <th style="text-align:right">Boshqaruv</th>
                    </tr>
                </thead>
                <tbody id="rows"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Projector Fullscreen QR Overlay -->
<div class="projector-overlay" id="projectorOverlay" aria-hidden="true">
    <div style="display:flex;align-items:center;justify-content:space-between;width:min(760px,94vw)">
        <div>
            <div style="font-size:20px;font-weight:800">Darsga kirish — QR Skaner</div>
            <div style="color:#94a3b8;font-size:14px" id="projectorCount">BiligAI ilovasidan skaner qiling</div>
        </div>
        <button type="button" class="btn ghost" id="projectorExit" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)">
            <x-icon name="minimize" size="16" />
            <span>Yopish</span>
        </button>
    </div>
    <div class="projector-qr" id="projectorQr"></div>
    <div style="width:min(440px,82vw)">
        <div class="bar" style="height:8px;background:rgba(255,255,255,.15)"><i id="projectorBar" style="width:100%"></i></div>
        <div style="display:flex;justify-content:space-between;margin-top:10px;color:#cbd5e1;font-size:15px;font-weight:600">
            <span>Yangi kodgacha: <span id="projectorLeft" class="num">-</span> s</span>
            <span>Tugashiga: <span id="projectorTimer" class="num">--:--</span></span>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<script>
const SID = {{ (int) $sessionId }};
let live = false, plannedEnd = 0, offset = 0, qrExpires = 0, lastToken = '', lessonId = 0, lastMonitor = null;
const $ = (id) => document.getElementById(id);
const showErr = (m) => $('err').innerHTML = m ? '<div class="flash err">' + App.esc(m) + '</div>' : '';

function drawQr(token) {
  if (token === lastToken) return;
  lastToken = token;
  const q = qrcode(0, 'M');
  q.addData(token);
  q.make();
  const svg = q.createSvgTag({ cellSize: 6, margin: 3, scalable: true });
  $('qr').innerHTML = svg;
  $('projectorQr').innerHTML = svg;
}

async function pullQr() {
  if (!live) return;
  try {
    const q = await App.api('/lessons/sessions/' + SID + '/qr');
    if (q) {
      offset = q.serverTimeMs - Date.now();
      qrExpires = q.expiresAt;
      drawQr(q.token);
    }
  } catch (e) {}
}

function renderStudents() {
  const m = lastMonitor;
  if (!m) return;
  const q = ($('stuSearch')?.value || '').trim().toLowerCase();
  const total = m.students.length;
  const locked = m.students.filter(s => s.lockStatus === 'LOCKED').length;
  const pending = m.students.filter(s => s.lockStatus === 'PENDING').length;
  const tamper = m.students.reduce((a, s) => a + (s.tamperCount || 0), 0);

  $('title').innerHTML = `O'quvchilar · ${locked}/${total} bloklangan`;
  $('projectorCount').textContent = `${locked} / ${total} o'quvchi telefonini blokladi`;
  $('sumStats').innerHTML =
    App.badge('green', locked + ' bloklangan') +
    (pending ? App.badge('amber', pending + ' kutilmoqda') : '') +
    App.badge('', (total - locked - pending) + ' boshqa') +
    (tamper ? App.badge('red', tamper + ' ta urinish ogohlantirishi') : '');

  const filtered = q ? m.students.filter(s => s.fullName.toLowerCase().includes(q)) : m.students;
  if (!filtered.length) {
    $('rows').innerHTML = '<tr><td colspan="5" class="muted" style="text-align:center;padding:28px">Mos o\'quvchi topilmadi</td></tr>';
    return;
  }

  $('rows').innerHTML = filtered.map(s => `<tr>
    <td>
      <div style="font-weight:600">${App.esc(s.fullName)}</div>
      ${s.tamperCount ? '<div style="margin-top:3px">' + App.badge('amber', 'Chiqish urinishi: ' + s.tamperCount) + '</div>' : ''}
    </td>
    <td>${App.attendance(s.attendance)}</td>
    <td>${App.lock(s.lockStatus)}</td>
    <td>${App.mode(s.enforcementMode)}</td>
    <td style="text-align:right;white-space:nowrap">
      ${live ? `<div style="display:inline-flex;gap:6px;align-items:center">
        <select data-mark="${s.studentId}" style="width:auto;margin-top:0;padding:5px 8px;font-size:12.5px">
          <option value="">Davomat…</option>
          <option value="PRESENT">Keldi</option>
          <option value="LATE">Kechikdi</option>
          <option value="ABSENT">Kelmadi</option>
        </select>
        ${s.lockStatus === 'LOCKED' ? `<button class="btn ghost sm" type="button" data-open="${s.lockId}" data-name="${App.esc(s.fullName)}">Ochish</button>
        <button class="btn soft sm" type="button" data-code="${s.lockId}" data-name="${App.esc(s.fullName)}">Kod</button>` : ''}
      </div>` : '<span class="muted">—</span>'}
    </td>
  </tr>`).join('');
}

async function pullMonitor() {
  try {
    const m = await App.api('/lessons/sessions/' + SID);
    showErr('');
    lastMonitor = m;
    live = m.session.status === 'LIVE';
    lessonId = m.session.lessonId;
    plannedEnd = new Date(m.session.plannedEndAt).getTime();
    offset = m.session.serverTimeMs - Date.now();

    $('qrCard').style.display = live ? '' : 'none';
    $('ctl').style.display = live ? '' : 'none';
    $('projectorBtn').style.display = live ? '' : 'none';
    if (!live) $('projectorOverlay').classList.remove('on');

    $('liveBadge').className = 'badge ' + (live ? 'green' : '');
    $('liveBadge').textContent = live ? 'Jarayonda' : 'Yakunlangan';
    $('subLine').textContent = live ? 'QR kod va telefon blokirovkasi real vaqtda kuzatilmoqda' : 'Dars yakunlangan — yakuniy hisobot';

    renderStudents();
  } catch (e) {
    showErr(e.message);
  }
}

function tick() {
  const now = Date.now() + offset;
  const rem = plannedEnd ? App.mmss(plannedEnd - now) : '--:--';
  $('sub').textContent = live ? rem : 'Yakunlangan';
  $('projectorTimer').textContent = rem;

  const left = Math.max(0, qrExpires - now);
  const sec = Math.ceil(left / 1000);
  const pct = Math.min(100, left / 200);
  $('qrleft').textContent = sec;
  $('projectorLeft').textContent = sec;
  $('qrbar').style.width = pct + '%';
  $('projectorBar').style.width = pct + '%';

  const barWrap = $('qrBarWrap');
  barWrap.classList.toggle('danger', sec <= 4);
  barWrap.classList.toggle('warn', sec > 4 && sec <= 8);

  if (live && qrExpires && left <= 500) pullQr();
}

$('stuSearch')?.addEventListener('input', renderStudents);

$('projectorBtn').onclick = () => { $('projectorOverlay').classList.add('on'); };
$('projectorExit').onclick = () => { $('projectorOverlay').classList.remove('on'); };
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') $('projectorOverlay').classList.remove('on'); });

document.addEventListener('change', async (e) => {
  const sid = e.target.dataset?.mark;
  if (!sid || !e.target.value) return;
  try {
    await App.api('/lessons/' + lessonId + '/attendance', {
      method: 'PUT',
      body: { items: [{ studentId: Number(sid), status: e.target.value }] }
    });
    App.toast('Davomat yangilandi');
    pullMonitor();
  } catch (x) { showErr(x.message); }
});

document.addEventListener('click', async (e) => {
  const t = e.target.closest('[data-open], [data-code]');
  if (!t) return;
  try {
    if (t.dataset?.open) {
      const reason = await App.prompt({
        title: 'Telefonni ochish',
        message: t.dataset.name + ' telefonini muddatidan oldin blokdan chiqarish sababi:',
        label: 'Sabab',
        confirmText: 'Blokdan chiqarish'
      });
      if (!reason) return;
      await App.api('/lock/' + t.dataset.open + '/override', { body: { reason } });
      App.toast(t.dataset.name + ' telefoni ochildi');
      pullMonitor();
    } else if (t.dataset?.code) {
      const r = await App.api('/lock/' + t.dataset.code + '/offline-code');
      App.showCode({
        title: 'Offline ochish kodi',
        subtitle: t.dataset.name + ' qurilmasi uchun vaqtinchalik kod:',
        code: r.code,
        validMin: Math.round(r.validForMs / 60000)
      });
    }
  } catch (x) { showErr(x.message); }
});

$('end').onclick = async () => {
  const ok = await App.confirm({
    title: 'Darsni yakunlash',
    message: "Darsni yakunlaysizmi? Barcha o'quvchilarning telefonlari avtomatik blokdan chiqariladi.",
    confirmText: 'Darsni yakunlash',
    danger: true
  });
  if (!ok) return;
  try {
    await App.api('/lessons/sessions/' + SID + '/end', { method: 'POST' });
    App.toast('Dars yakunlandi');
    pullMonitor();
  } catch (x) { showErr(x.message); }
};

$('openAll').onclick = async () => {
  const reason = await App.prompt({
    title: 'Hammasini blokdan chiqarish',
    message: 'Butun guruhni muddatidan oldin blokdan chiqarish sababini kiriting:',
    label: 'Sabab',
    confirmText: 'Hammasini ochish'
  });
  if (!reason) return;
  try {
    await App.api('/lessons/sessions/' + SID + '/override', { body: { reason } });
    App.toast('Barcha telefonlar blokdan chiqarildi');
    pullMonitor();
  } catch (x) { showErr(x.message); }
};

pullMonitor().then(pullQr);
setInterval(pullMonitor, 3000);
setInterval(tick, 500);
setInterval(pullQr, 10000);
</script>
@endpush
