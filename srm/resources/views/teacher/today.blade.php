@extends('layouts.app')
@section('title', 'Bugungi darslar — BiligAI')
@section('crumb', 'Bugungi darslar')
@section('content')
<div class="page-head">
    <div>
        <h1>Bugungi darslar</h1>
        <p class="sub">{{ now()->locale('uz')->translatedFormat('d.m.Y') }} · Darslarni boshlash va jonli nazorat qilish</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn ghost" id="refreshBtn"><x-icon name="refresh" size="15" />Yangilash</button>
        <a class="btn ghost" href="/teacher/groups"><x-icon name="layers" size="15" />Guruhlarim</a>
    </div>
</div>

<div id="err"></div>
<div id="list" class="grid g2">
    <div class="card empty">Yuklanmoqda…</div>
</div>
@endsection
@push('scripts')
<script>
const STATUS = {
  LIVE: ['green', 'Jarayonda'],
  ENDED: ['', 'Yakunlangan'],
  CANCELLED: ['red', 'Bekor qilingan'],
  SCHEDULED: ['blue', 'Rejalashtirilgan']
};

async function load() {
  try {
    const rows = await App.api('/teacher/lessons');
    document.getElementById('err').innerHTML = '';
    const list = document.getElementById('list');
    if (!rows.length) {
      list.innerHTML = '<div class="card empty" style="grid-column:1/-1"><div class="empty-ico"><svg class="ico" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85"><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></div><div><b>Bugun darslar yo\'q</b></div><div class="muted">Rejalashtirilgan darslar bu yerda ko\'rinadi.</div></div>';
      return;
    }
    list.innerHTML = rows.map(l => {
      const [tone, label] = STATUS[l.status] || ['', l.status];
      const isLive = l.status === 'LIVE';
      let action = '';
      if (l.status === 'SCHEDULED') {
        action = `<a class="btn" href="/teacher/lessons/${l.id}/start">Darsni boshlash →</a>`;
      } else if (isLive && l.session) {
        action = `<a class="btn" href="/teacher/sessions/${l.session.id}">Jonli monitor →</a>`;
      } else if (l.session) {
        action = `<a class="btn ghost sm" href="/teacher/sessions/${l.session.id}">Natijalarni ko'rish</a>`;
      }
      return `<div class="card" style="margin-bottom:0;${isLive ? 'border-color:rgba(16,185,129,.45);box-shadow:0 0 0 3px rgba(16,185,129,.08)' : ''}">
        <div class="row" style="justify-content:space-between;align-items:flex-start">
          <div>
            <div style="font-size:17px;font-weight:700;display:flex;align-items:center;gap:8px">
              ${isLive ? '<span class="pulse-dot"></span>' : ''}${App.esc(l.group.name)}
            </div>
            <div class="muted num" style="margin-top:4px">${App.time(l.plannedStartAt)} – ${App.time(l.plannedEndAt)}</div>
          </div>
          ${App.badge(tone, label)}
        </div>
        <div style="margin-top:16px;padding-top:12px;border-top:1px solid var(--line-soft);display:flex;justify-content:space-between;align-items:center">
          <span class="muted" style="font-size:12.5px">${isLive ? 'QR kod va fokus faol' : (l.status === 'SCHEDULED' ? 'Kamera orqali boshlash' : 'Sessiya yakunlangan')}</span>
          ${action}
        </div>
      </div>`;
    }).join('');
  } catch (e) {
    document.getElementById('err').innerHTML = '<div class="flash err">' + App.esc(e.message) + '</div>';
  }
}
document.getElementById('refreshBtn')?.addEventListener('click', load);
load();
setInterval(load, 30000);
</script>
@endpush
