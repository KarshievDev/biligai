/* BiligAI demo — deterministik animatsiya: renderFrame(t) har qanday vaqt uchun bir xil kadr chizadi. */
(function () {
  'use strict';
  const TL = window.TIMELINE;
  const SC = {}; TL.scenes.forEach((s) => (SC[s.id] = s));
  const $ = (q, r = document) => r.querySelector(q);
  const $$ = (q, r = document) => Array.from(r.querySelectorAll(q));
  const clamp = (v, a = 0, b = 1) => Math.max(a, Math.min(b, v));
  const eOut = (x) => 1 - Math.pow(1 - x, 3);
  const eInOut = (x) => (x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2);
  const eBack = (x) => { const c1 = 1.70158, c3 = c1 + 1; return 1 + c3 * Math.pow(x - 1, 3) + c1 * Math.pow(x - 1, 2); };
  const prog = (local, a, d = 0.5) => clamp((local - a) / d);
  const at = (sc, expr) => window.resolveAt(expr, sc);
  const fmt = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  function mulberry(seed) { return function () { seed |= 0; seed = (seed + 0x6d2b79f5) | 0; let t = Math.imul(seed ^ (seed >>> 15), 1 | seed); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; }; }

  /* ---------------- ikonlar ---------------- */
  const IC = {
    home: 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
    users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
    user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
    layers: 'M12 2 2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5',
    calendar: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    book: 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z',
    award: 'M12 15a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM8.21 13.89 7 23l5-3 5 3-1.21-9.12',
    phone: 'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM12 18h.01',
    phonecall: 'M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z',
    radio: 'M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM16.24 7.76a6 6 0 0 1 0 8.49M7.76 16.24a6 6 0 0 1 0-8.49M19.07 4.93a10 10 0 0 1 0 14.14M4.93 19.07a10 10 0 0 1 0-14.14',
    card: 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM2 10h20',
    pin: 'M12 21s-7-6.5-7-12a7 7 0 0 1 14 0c0 5.5-7 12-7 12zM12 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
    clock: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
    check: 'M20 6 9 17l-5-5',
    chart: 'M3 3v18h18M8 17V11M13 17V7M18 17v-4',
    trend: 'M23 6l-9.5 9.5-5-5L1 18M17 6h6v6',
    school: 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M10 10h4',
    clipboard: 'M9 2h6v4H9zM16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2',
    heart: 'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z',
    chev: 'M6 9l6 6 6-6',
    plus: 'M12 5v14M5 12h14',
    star: 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z',
    msg: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
    qr: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4M20 17v.01',
    shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
    lock: 'M6 11h12a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1zM8 11V7a4 4 0 0 1 8 0v4',
    play: 'M7 4l13 8-13 8z',
    file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5',
    sparkles: 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9zM19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z',
    search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.35-4.35',
    calc: 'M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM8 6h8v4H8zM8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01M16 18h.01',
    globe: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z',
    code: 'M16 18l6-6-6-6M8 6l-6 6 6 6',
    atom: 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM20.2 20.2c2-2-.4-7.7-5.4-12.6S3.8 1.8 1.8 3.8s.4 7.7 5.4 12.6 11 6.8 13 4.8zM3.8 20.2c-2-2 .4-7.7 5.4-12.6s11-6.8 12.9-4.8-.4 7.7-5.4 12.6-10.9 6.8-12.9 4.8z',
    mic: 'M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3zM19 10v2a7 7 0 0 1-14 0v-2M12 19v3',
    volume: 'M11 5 6 9H2v6h4l5 4zM15.54 8.46a5 5 0 0 1 0 7.07M19.07 4.93a10 10 0 0 1 0 14.14',
  };
  const svgIcon = (n) => `<svg class="ic" viewBox="0 0 24 24"><path d="${IC[n] || IC.check}"/></svg>`;
  $$('i[data-i]').forEach((el) => { el.outerHTML = svgIcon(el.dataset.i); });

  /* ---------------- soxta QR ---------------- */
  function makeQR(seed) {
    const N = 29, r = mulberry(seed * 7919 + 13);
    let s = `<svg viewBox="0 0 ${N} ${N}" shape-rendering="crispEdges"><rect width="${N}" height="${N}" fill="#fff"/>`;
    const finder = (x, y) => (s += `<rect x="${x}" y="${y}" width="7" height="7" fill="#0f172a"/><rect x="${x + 1}" y="${y + 1}" width="5" height="5" fill="#fff"/><rect x="${x + 2}" y="${y + 2}" width="3" height="3" fill="#0f172a"/>`);
    const reserved = (x, y) => (x < 8 && y < 8) || (x > N - 9 && y < 8) || (x < 8 && y > N - 9);
    for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) {
      if (reserved(x, y)) continue;
      let on = r() < 0.48;
      if (y === 6) on = x % 2 === 0; if (x === 6) on = y % 2 === 0;
      if (x >= 20 && x <= 24 && y >= 20 && y <= 24) on = (x === 20 || x === 24 || y === 20 || y === 24 || (x === 22 && y === 22));
      if (on) s += `<rect x="${x}" y="${y}" width="1" height="1" fill="#0f172a"/>`;
    }
    finder(0, 0); finder(N - 7, 0); finder(0, N - 7);
    return s + '</svg>';
  }

  /* ---------------- fon nuqtalari ---------------- */
  const dotsEl = $('#dots'); const DOTS = [];
  { const r = mulberry(42); for (let i = 0; i < 46; i++) { const d = document.createElement('i'); d.className = 'dot'; dotsEl.appendChild(d); DOTS.push({ el: d, x: r() * 1920, y: r() * 1080, sp: 8 + r() * 22, a: 0.15 + r() * 0.45, ph: r() * 6 }); } }

  /* ---------------- generik animatsiyalar ---------------- */
  const SCENE_EL = {}; const GEN = {};
  TL.scenes.forEach((s) => {
    const root = $('#sc-' + s.id); SCENE_EL[s.id] = root;
    const g = { ins: [], counts: [], grows: [], draws: [] };
    $$('[data-in]', root).forEach((el) => g.ins.push({ el, t: at(s, el.dataset.in), fx: el.dataset.fx || 'up', d: Number(el.dataset.d || 0.5) }));
    $$('[data-count]', root).forEach((el) => g.counts.push({ el, t: at(s, el.dataset.cat || 0), v: Number(el.dataset.count), suf: el.dataset.suffix || '' }));
    $$('[data-h]', root).forEach((el) => g.grows.push({ el, t: at(s, el.dataset.gat || 0), h: Number(el.dataset.h) }));
    $$('[data-draw]', root).forEach((el) => { const L = el.getTotalLength(); el.style.strokeDasharray = L; g.draws.push({ el, t: at(s, el.dataset.draw), d: Number(el.dataset.dd || 1), L }); });
    GEN[s.id] = g;
  });
  function applyGeneric(id, local) {
    const g = GEN[id];
    for (const it of g.ins) {
      const p = clamp((local - it.t) / it.d);
      const e = eOut(p);
      let tr = '';
      switch (it.fx) {
        case 'up': tr = `translateY(${30 * (1 - e)}px)`; break;
        case 'down': tr = `translateY(${-30 * (1 - e)}px)`; break;
        case 'rise': tr = `translateY(${70 * (1 - e)}px) scale(${0.95 + 0.05 * e})`; break;
        case 'left': tr = `translateX(${50 * (1 - e)}px)`; break;
        case 'right': tr = `translateX(${120 * (1 - e)}px)`; break;
        case 'pop': tr = `scale(${0.6 + 0.4 * eBack(p)})`; break;
        case 'zoom': tr = `scale(${0.25 + 0.75 * eBack(p)})`; break;
        default: tr = '';
      }
      it.el.style.opacity = p;
      it.el.style.transform = tr;
    }
    for (const c of g.counts) c.el.textContent = fmt(Math.round(c.v * eOut(clamp((local - c.t) / 1.1)))) + c.suf;
    for (const b of g.grows) b.el.style.height = b.h * eOut(clamp((local - b.t) / 0.7)) + '%';
    for (const d of g.draws) d.el.style.strokeDashoffset = d.L * (1 - eInOut(clamp((local - d.t) / d.d)));
  }

  /* ---------------- kursor ---------------- */
  const cursorEl = $('#cursor'), rippleEl = $('#ripple');
  let stageScale = 1;
  function pointOf(target) {
    if (Array.isArray(target)) return { x: target[0], y: target[1] };
    const el = $(target); const r = el.getBoundingClientRect(); const sr = $('#stage').getBoundingClientRect();
    return { x: (r.left - sr.left + r.width / 2) / stageScale, y: (r.top - sr.top + r.height / 2) / stageScale };
  }
  const CURSOR = {
    crm: [['#kpi+0.6', [1250, 760]], ['#click-0.9', [700, 640]], ['#click', '#crm-nav-sched', true], ['#click+1.4', [1180, 640]]],
    school: [['#toggle-0.7', [1000, 560]], ['#toggle', '#sch-toggle-b', true], ['#click-0.9', [1400, 420]], ['#click', '#sch-branch', true], ['#click+0.9', '#sch-br2']],
    groups: [[0.1, [1300, 820]], ['#click-0.8', [800, 560]], ['#click', '#grp-target', true], ['#click+1.2', [1250, 700]]],
    courses: [[0.2, [1300, 840]], ['#click-0.7', [700, 520]], ['#click', '#crs-target', true], ['#q1-0.45', '#q1-opt'], ['#q1', '#q1-opt', true], ['#q2-0.45', '#q2-opt'], ['#q2', '#q2-opt', true], ['#result+0.6', [1300, 780]]],
    ai: [['@n1', [1500, 560]], ['#mic-0.8', '#ai-mic'], ['#mic', '#ai-mic', true], ['#mic+0.9', [1420, 760]], ['#mic2-0.7', '#ai-mic'], ['#mic2', '#ai-mic', true], ['#mic2+0.8', [1440, 770]]],
  };
  function drawCursor(id, local, sceneOp) {
    const path = CURSOR[id];
    if (!path) return false;
    const s = SC[id];
    const pts = path.map(([e, tg, click]) => ({ t: at(s, e), tg, click: !!click }));
    if (local < pts[0].t - 0.4) return false;
    let pos;
    if (local <= pts[0].t) pos = pointOf(pts[0].tg);
    else if (local >= pts[pts.length - 1].t) pos = pointOf(pts[pts.length - 1].tg);
    else {
      for (let k = 0; k < pts.length - 1; k++) {
        if (local >= pts[k].t && local <= pts[k + 1].t) {
          const a = pointOf(pts[k].tg), b = pointOf(pts[k + 1].tg);
          const q = eInOut((local - pts[k].t) / Math.max(0.001, pts[k + 1].t - pts[k].t));
          pos = { x: a.x + (b.x - a.x) * q, y: a.y + (b.y - a.y) * q };
          break;
        }
      }
    }
    let sc = 1, rip = null;
    for (const p of pts) if (p.click && local >= p.t && local < p.t + 0.5) { const q = (local - p.t) / 0.5; rip = q; if (q < 0.25) sc = 0.82; }
    const op = clamp((local - (pts[0].t - 0.4)) / 0.4) * sceneOp;
    cursorEl.style.opacity = op;
    cursorEl.style.transform = `translate(${pos.x - 5.7}px, ${pos.y - 2.8}px) scale(${sc})`;
    if (rip !== null) { rippleEl.style.opacity = (1 - rip) * op; rippleEl.style.transform = `translate(${pos.x}px, ${pos.y}px) scale(${0.3 + 1.1 * rip})`; }
    else rippleEl.style.opacity = 0;
    return true;
  }

  /* ---------------- sahnaga xos ---------------- */
  const FX = {};

  // 2. CRM
  {
    const box = $('#crm-sched'); const W = 1170, H = 600, L = 70, HD = 44; const cw = (W - L) / 6; const hh = (H - HD) / 10;
    ['Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba'].forEach((d, i) => { const e = document.createElement('div'); e.className = 'hd'; e.style.left = L + i * cw + 'px'; e.style.width = cw + 'px'; e.textContent = d; box.appendChild(e); });
    for (let h = 0; h < 10; h++) { const e = document.createElement('div'); e.className = 'tl'; e.style.top = HD + h * hh + 6 + 'px'; e.textContent = (9 + h) + ':00'; box.appendChild(e); const l = document.createElement('div'); l.className = 'hl'; l.style.top = HD + h * hh + 'px'; box.appendChild(l); }
    const C = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6', '#ef4444'];
    const L2 = [[0, 9, 1.5, 'Matematika 9-A', '101 · B. Aliyev', 0], [0, 11, 1.5, 'IELTS B2', '205 · D. Karimova', 1], [0, 14, 2, 'Python', 'IT-2 · S. Usmonov', 2], [0, 16.5, 1.5, 'Ingliz A2', '205', 3],
      [1, 9, 2, 'Fizika', '103 · B. Aliyev', 4], [1, 12, 1.5, 'Rus tili A2', '304 · N. Saidova', 5], [1, 15, 2, 'IELTS B1', '205', 1], [2, 9, 1.5, 'Matematika 9-A', '101', 0], [2, 11, 1.5, 'IELTS B2', '205', 1], [2, 14, 1.5, 'Matematika 7-B', '103', 3],
      [2, 16, 2, 'Python', 'IT-2', 2], [3, 10, 2, 'Kimyo', '102', 6], [3, 13, 1.5, 'Rus tili A2', '304', 5], [3, 16, 1.5, 'IELTS B1', '205', 1], [4, 9, 1.5, 'Matematika 9-A', '101', 0], [4, 11, 1.5, 'IELTS B2', '205', 1],
      [4, 14, 2, 'Python', 'IT-2', 2], [4, 16.5, 1.5, 'Ingliz A2', '205', 3], [5, 9, 1.5, 'Fizika', '103', 4], [5, 11, 2, 'Olimpiada', 'Onlayn', 6], [5, 14, 2, 'IELTS Mock', '205', 1]];
    FX.crmBlocks = L2.map(([d, st, du, n, r, c], i) => { const e = document.createElement('div'); e.className = 'les'; e.style.left = L + d * cw + 6 + 'px'; e.style.width = cw - 12 + 'px'; e.style.top = HD + (st - 9) * hh + 4 + 'px'; e.style.height = du * hh - 8 + 'px'; e.style.background = C[c]; e.innerHTML = `${n}<small>${r}</small>`; box.appendChild(e); return { e, k: i }; });
  }
  FX.crm = (l, s) => {
    const ev = s.events;
    $('#crm-nav-home').classList.toggle('on', l < ev.click);
    $('#crm-nav-sched').classList.toggle('on', l >= ev.click);
    $('#crm-crumb').textContent = l >= ev.click ? 'Direktor paneli › Dars jadvali' : 'Direktor paneli';
    $('#crm-v1').style.opacity = 1 - prog(l, ev.sched - 0.15, 0.3);
    const v2 = prog(l, ev.sched, 0.35); $('#crm-v2').style.opacity = v2; $('#crm-v2').style.transform = `translateY(${20 * (1 - eOut(v2))}px)`;
    for (const b of FX.crmBlocks) { const p = prog(l, ev.sched + 0.25 + b.k * 0.05, 0.35); b.e.style.opacity = p; b.e.style.transform = `scale(${0.7 + 0.3 * eBack(p)})`; }
  };

  // 3. Maktab
  FX.school = (l, s) => {
    const ev = s.events; const a = $('#sch-toggle-a'), b = $('#sch-toggle-b'), k = $('#sch-knob');
    const p = eInOut(prog(l, ev.toggle, 0.35));
    k.style.left = a.offsetLeft + (b.offsetLeft - a.offsetLeft) * p + 'px';
    k.style.width = a.offsetWidth + (b.offsetWidth - a.offsetWidth) * p + 'px';
    a.classList.toggle('on', p < 0.5); b.classList.toggle('on', p >= 0.5);
    const m = prog(l, ev.menu, 0.2); const menu = $('#sch-menu'); menu.style.opacity = m; menu.style.transform = `translateY(${-8 * (1 - m)}px)`;
    $('#sch-br2').classList.toggle('hv', l >= ev.click + 0.9);
  };

  // 4. Ustoz
  FX.teacher = (l, s) => { $$('#t-stars .s').forEach((el, i) => el.classList.toggle('on', l >= s.events.stars + i * 0.1)); };

  // 5. Guruhlar
  FX.groups = (l, s) => {
    const ev = s.events;
    $('#grp-target').classList.toggle('sel', l >= ev.click - 0.1);
    $('#grp-crumb').textContent = l >= ev.detail ? 'Guruhlarim › IELTS B2 · 3-guruh' : 'Guruhlarim';
    $('#grp-v1').style.opacity = 1 - prog(l, ev.detail - 0.1, 0.3);
    const v = prog(l, ev.detail, 0.35); $('#grp-v2').style.opacity = v; $('#grp-v2').style.transform = `translateX(${30 * (1 - eOut(v))}px)`;
    $('#grp-ring').style.strokeDashoffset = 314 * (1 - (14 / 24) * eOut(prog(l, ev.detail + 0.4, 0.9)));
  };

  // 6. Jonli dars
  const LS_NAMES = [['SR', 'Sevara Rahimova'], ['OM', 'Otabek Mirzayev'], ['MN', 'Madina Nazarova'], ['JT', 'Jasur Toshmatov'], ['LA', 'Laylo Akramova'], ['DY', 'Doniyor Yusupov'], ['NK', 'Nilufar Komilova'], ['BX', 'Bobur Xolmatov']];
  {
    const list = $('#ls-list');
    FX.lsRows = LS_NAMES.map(([ini, nm]) => { const d = document.createElement('div'); d.className = 'it'; d.innerHTML = `<span class="mini"><span class="av">${ini}</span></span><span class="nm2">${nm}<small></small></span><span class="badge b-wait">Kutilmoqda</span>`; list.appendChild(d); return { d, b: d.querySelector('.badge'), sm: d.querySelector('small'), nm }; });
  }
  let qrSeed = -1;
  const pad = (n) => String(n).padStart(2, '0');
  const hms = (sec) => { sec = Math.max(0, Math.floor(sec)); return `${Math.floor(sec / 3600)}:${pad(Math.floor(sec / 60) % 60)}:${pad(sec % 60)}`; };
  FX.lesson = (l, s) => {
    const ev = s.events;
    const f = l - ev.shutter; $('#ls-flash').style.opacity = f >= 0 && f < 0.45 ? (f < 0.06 ? f / 0.06 : 1 - (f - 0.06) / 0.39) * 0.95 : 0;
    const cyc = l + 11; const seed = Math.floor(cyc / 20); const n = 20 - (cyc % 20);
    if (seed !== qrSeed) { qrSeed = seed; const q = makeQR(seed + 3); $('#ls-qr').innerHTML = q; $('#cam-qr').innerHTML = q; }
    $('#ls-qn').textContent = Math.ceil(n); $('#ls-qring').style.strokeDashoffset = 188.5 * (1 - n / 20);
    $('#ls-time').textContent = '14:' + pad(Math.floor((7 + l) / 60)) + ':' + pad(Math.floor(7 + l) % 60);
    $('#ls-left').textContent = hms(4793 - l);
    const arr = [ev.qr + 0.6, ev.qr + 1.4, ev.qr + 2.3, ev.beep + 0.15, ev.beep + 1.1, ev.lock + 0.4, ev.lock + 1.5, 1e9];
    let cnt = 3;
    FX.lsRows.forEach((r, i) => {
      const t0 = arr[i]; const isJ = i === 3;
      let cls = 'b-wait', txt = 'Kutilmoqda', sm = '';
      if (l >= t0) { cnt++; if (isJ && l < ev.lock) { cls = 'b-ind'; txt = 'Keldi · QR'; sm = '14:02 · Android'; } else { cls = 'b-ok'; txt = '🔒 Fokusda'; sm = isJ ? '14:02 · to\'liq bloklangan' : '14:0' + (i < 3 ? 1 : 2) + ' · QR'; } }
      r.b.className = 'badge ' + cls; r.b.textContent = txt; r.sm.textContent = sm;
      r.d.style.background = l >= t0 && l < t0 + 0.6 ? 'rgba(16,185,129,.08)' : '';
    });
    cnt += Math.floor(4 * clamp((l - ev.lock) / (s.dur - ev.lock)));
    $('#ls-cnt').textContent = Math.min(15, cnt);
    // telefon ekranlari
    const views = [['#pv-home', -1, ev.scan - 0.3], ['#pv-cam', ev.scan - 0.3, ev.beep + 0.1], ['#pv-ok', ev.beep + 0.1, ev.lock], ['#pv-lock', ev.lock, 1e9]];
    for (const [q, a, b] of views) $(q).style.opacity = a < 0 ? 1 - prog(l, b, 0.25) : prog(l, a, 0.25) * (1 - prog(l, b, 0.25));
    $('#cam-line').style.top = 8 + 84 * (0.5 + 0.5 * Math.sin(l * 4)) + '%';
    $('#ps-st').style.color = l >= ev.scan - 0.3 && l < ev.beep + 0.1 || l >= ev.lock ? '#fff' : '#0f172a';
    $('#lk-cd').textContent = hms(4798 - Math.max(0, l - ev.lock));
    const pp = prog(l, ev.parent - 0.5, 0.5); const ph = $('#ph-parent');
    ph.style.opacity = pp; ph.style.transform = `translateX(${160 * (1 - eOut(pp))}px) rotate(${5 * eOut(pp)}deg)`;
    const nt = prog(l, ev.parent, 0.35); const nn = $('#pp-notif'); nn.style.opacity = nt; nn.style.transform = `translateY(${-30 * (1 - eOut(nt))}px) scale(${0.9 + 0.1 * eBack(nt)})`;
    $('#ph-student').style.filter = pp > 0 ? `brightness(${1 - 0.25 * pp})` : '';
  };

  // 8. Kurslar
  FX.courses = (l, s) => {
    const ev = s.events;
    $('#crs-target').classList.toggle('sel', l >= ev.click - 0.1);
    const mo = prog(l, ev.test - 0.15, 0.3) * (1 - prog(l, ev.lessons - 0.35, 0.3)); const m = $('#crs-modal'); m.style.opacity = mo; m.style.visibility = mo > 0 ? 'visible' : 'hidden';
    $('.modal', m).style.transform = `scale(${0.9 + 0.1 * eBack(prog(l, ev.test - 0.15, 0.4))})`;
    $('#q1-opt').classList.toggle('pick', l >= ev.q1); $('#q2-opt').classList.toggle('pick', l >= ev.q2);
    $('#crs-q1').style.opacity = 1 - prog(l, ev.q1 + 0.3, 0.2);
    $('#crs-q2').style.opacity = prog(l, ev.q1 + 0.4, 0.2) * (1 - prog(l, ev.result - 0.25, 0.2));
    const rp = prog(l, ev.result - 0.15, 0.2); $('#crs-res').style.opacity = rp;
    const rr = eOut(prog(l, ev.result - 0.1, 0.9)); $('#crs-ring').style.strokeDashoffset = 389.6 * (1 - 0.68 * rr); $('#crs-pct').textContent = Math.round(68 * rr) + '%';
    $('#crs-v1').style.opacity = 1 - prog(l, ev.lessons - 0.3, 0.3);
    $('#crs-v2').style.opacity = prog(l, ev.lessons - 0.2, 0.3);
    const un = l >= ev.unlock; const l3 = $('#crs-l3');
    l3.className = 'ls ' + (un ? 'cur' : 'lock');
    $('#crs-l3n').innerHTML = svgIcon(un ? 'play' : 'lock');
    $('#crs-l3s').textContent = un ? 'Ochildi — davom etish →' : 'Oldingi dars topshirig\'idan keyin ochiladi';
    const g = prog(l, ev.unlock, 0.6); l3.style.transform = un ? `scale(${1 + 0.04 * Math.sin(g * Math.PI)})` : '';
  };

  // 9. AI
  {
    const wv = $('#ai-wave'); FX.waveBars = []; for (let i = 0; i < 34; i++) { const b = document.createElement('i'); wv.appendChild(b); FX.waveBars.push(b); }
    const mk = (id, n, cls) => { const c = $(id); for (let i = 0; i < 6; i++) { const e = document.createElement('i'); c.appendChild(e); } return $$('i', c); };
    FX.fb1 = mk('#fb1c'); FX.fb2 = mk('#fb2c'); FX.fb3 = mk('#fb3c');
  }
  function typed(text, p) { const n = Math.round(text.length * clamp(p)); return n >= text.length ? text : text.slice(0, n) + '<span class="caret"></span>'; }
  FX.ai = (l, s) => {
    const ev = s.events, c = s.cues;
    const inC = (k) => l >= c[k].start && l < c[k].start + c[k].dur;
    const show = (id, from) => { const e = $(id); e.style.display = l >= from ? '' : 'none'; if (l >= from) { const p = prog(l, from, 0.3); e.style.opacity = p; e.style.transform = `translateY(${16 * (1 - eOut(p))}px)`; } return e; };
    const m1 = show('#m-s1', c.s1.start); $('span:last-child', m1).innerHTML = typed(c.s1.text, (l - c.s1.start) / (c.s1.dur * 0.92));
    const ma = show('#m-a1', c.s1.start + c.s1.dur + 0.05);
    $('span:last-child', ma).innerHTML = l < c.a1.start ? '<b style="letter-spacing:3px">• • •</b>' : typed(c.a1.text, (l - c.a1.start) / (c.a1.dur * 0.95));
    const m2 = show('#m-s2', c.s2.start); $('span:last-child', m2).innerHTML = typed(c.s2.text, (l - c.s2.start) / (c.s2.dur * 0.9));
    const m3 = show('#m-a2', c.a2.start - 0.1); $('span:last-child', m3).innerHTML = typed(c.a2.text, (l - c.a2.start) / (c.a2.dur * 0.95));
    const rec = (l >= ev.mic && l < c.s1.start + c.s1.dur + 0.1) || (l >= ev.mic2 && l < c.s2.start + c.s2.dur + 0.1);
    const think = (l >= c.s1.start + c.s1.dur + 0.1 && l < c.a1.start) || (l >= c.s2.start + c.s2.dur + 0.1 && l < c.a2.start);
    const aiTalk = inC('a1') || inC('a2'); const stTalk = inC('s1') || inC('s2');
    const mic = $('#ai-mic'); mic.classList.toggle('rec', rec);
    [['#mic-p1', 0], ['#mic-p2', 0.5]].forEach(([q, o]) => { const e = $(q); const ph = ((l * 1.3) + o) % 1; e.style.opacity = rec ? (1 - ph) * 0.9 : 0; e.style.transform = `scale(${1 + ph * 0.9})`; });
    const st = rec ? 'Tinglayapman…' : think ? 'O\'ylayapman…' : aiTalk ? 'Gapiryapti…' : 'Bosing va gapiring';
    $('#ai-state').textContent = st; $('#ai-st').textContent = rec ? 'Eshityapti' : think ? 'Tahlil qilyapti' : aiTalk ? 'Ovozli javob' : 'Ovozli rejim · tayyor';
    FX.waveBars.forEach((b, i) => {
      let h = 6, col = '#334155';
      if (stTalk || aiTalk) {
        const amp = Math.abs(Math.sin(l * 11 + i * 1.7) * Math.sin(l * 5.3 + i * 0.63)) * (0.55 + 0.45 * Math.abs(Math.sin(l * 2.1 + i * 0.2)));
        h = 8 + 50 * amp; col = stTalk ? '#38bdf8' : '#a78bfa';
      } else if (rec) { h = 6 + 4 * Math.abs(Math.sin(l * 6 + i)); col = '#f87171'; }
      b.style.height = h + 'px'; b.style.background = col;
    });
    const orb = $('#ai-orb');
    const amp = aiTalk ? 0.06 + 0.06 * Math.abs(Math.sin(l * 9)) : think ? 0.04 * Math.sin(l * 6) : 0.015 * Math.sin(l * 2);
    orb.style.transform = `scale(${1 + amp})`; orb.style.filter = think ? `hue-rotate(${(l * 120) % 360}deg)` : '';
    orb.style.boxShadow = aiTalk ? `0 0 ${30 + 40 * Math.abs(Math.sin(l * 9))}px rgba(167,139,250,.9)` : '';
    // kasr vizuali
    const f1 = prog(l, ev.frac1 - 0.3, 0.4), f2 = prog(l, ev.frac2 - 0.3, 0.4), f3 = prog(l, ev.frac3 - 0.3, 0.4);
    $('#fb1').style.opacity = 0.25 + 0.75 * f1; $('#fb2').style.opacity = 0.25 + 0.75 * f2; $('#fb3').style.opacity = 0.25 + 0.75 * f3;
    FX.fb1.forEach((e, i) => (e.className = i < 3 && l >= ev.frac1 - 0.3 + i * 0.12 ? 'a' : ''));
    FX.fb2.forEach((e, i) => (e.className = i < 2 && l >= ev.frac2 - 0.3 + i * 0.12 ? 'b' : ''));
    FX.fb3.forEach((e, i) => (e.className = l >= ev.frac3 - 0.3 + i * 0.1 ? (i < 3 ? 'a' : i < 5 ? 'b' : '') : ''));
    const r = $('#ai-eqr'); if (l >= ev.frac3) { r.textContent = '5/6'; r.style.color = '#047857'; } else { r.textContent = '?'; r.style.color = '#94a3b8'; }
    const an = prog(l, ev.frac3 + 0.2, 0.4); $('#ai-ans').style.opacity = an; $('#ai-ans').style.transform = `scale(${0.85 + 0.15 * eBack(an)})`;
  };

  /* ---------------- subtitrlar ---------------- */
  const SUBS = [];
  TL.scenes.forEach((s) => Object.values(s.cues).forEach((c) => {
    const parts = []; let cur = '';
    c.text.split(/(?<=[.!?])\s+/).forEach((sen) => { if ((cur + ' ' + sen).trim().length > 96 && cur) { parts.push(cur.trim()); cur = sen; } else cur = (cur + ' ' + sen).trim(); });
    if (cur) parts.push(cur);
    const total = parts.reduce((a, p) => a + p.length, 0); let t0 = s.start + c.start;
    parts.forEach((p) => { const d = c.dur * (p.length / total); SUBS.push({ a: t0, b: t0 + d, text: p, who: c.voice }); t0 += d; });
  }));
  const WHO = { S: "O'quvchi", A: 'AI Assistent', N: '' };

  /* ---------------- asosiy render ---------------- */
  const CONTENT = TL.scenes.filter((s) => s.id !== 'intro' && s.id !== 'outro');
  function renderFrame(t) {
    const g1 = $('#g1'), g2 = $('#g2');
    g1.style.transform = `translate(${180 + 140 * Math.sin(t * 0.21)}px, ${-120 + 90 * Math.cos(t * 0.17)}px)`;
    g2.style.transform = `translate(${1250 + 160 * Math.cos(t * 0.15)}px, ${560 + 100 * Math.sin(t * 0.23)}px)`;
    for (const d of DOTS) { const y = ((d.y - t * d.sp) % 1080 + 1080) % 1080; d.el.style.transform = `translate(${d.x + 14 * Math.sin(t * 0.5 + d.ph)}px, ${y}px)`; d.el.style.opacity = d.a * (0.6 + 0.4 * Math.sin(t * 1.3 + d.ph)); }

    let cursorShown = false; let hud = 0; let active = null;
    TL.scenes.forEach((s, i) => {
      const local = t - s.start; const el = SCENE_EL[s.id];
      const last = i === TL.scenes.length - 1;
      const vis = local >= 0 && (last || local < s.dur + 0.4);
      if (!vis) { el.style.visibility = 'hidden'; el.style.opacity = 0; return; }
      const op = (i === 0 ? 1 : clamp(local / 0.4)) * (last ? 1 : 1 - clamp((local - s.dur) / 0.4));
      el.style.visibility = 'visible'; el.style.opacity = op;
      el.style.transform = i === 0 ? '' : `scale(${1.015 - 0.015 * eOut(clamp(local / 0.6))})`;
      applyGeneric(s.id, local);
      if (FX[s.id]) FX[s.id](local, s);
      if (local < s.dur) active = s;
      if (!cursorShown && drawCursor(s.id, local, op)) cursorShown = true;
      if (s.id !== 'intro' && s.id !== 'outro') hud = Math.max(hud, op);
    });
    if (!cursorShown) { cursorEl.style.opacity = 0; rippleEl.style.opacity = 0; }
    $('#chip').style.opacity = hud; $('#hudLogo').style.opacity = hud;
    if (active) { const ci = CONTENT.indexOf(active); if (ci >= 0) { $('#chipNum').textContent = pad(ci + 1) + ' / ' + pad(CONTENT.length); $('#chipTxt').textContent = active.title; } }
    const sub = SUBS.find((x) => t >= x.a - 0.05 && t < x.b + 0.15);
    const box = $('#subBox');
    if (sub) { box.style.opacity = clamp((t - sub.a + 0.05) / 0.15); $('#subTxt').textContent = sub.text; const w = $('#subWho'); w.className = sub.who; w.textContent = WHO[sub.who]; }
    else box.style.opacity = 0;
    $('#progBar').style.width = (100 * t / TL.total).toFixed(3) + '%';
  }
  window.renderFrame = renderFrame;

  /* ---------------- oldindan ko'rish rejimi ---------------- */
  const params = new URLSearchParams(location.search);
  window.__ready = document.fonts.ready.then(() => { renderFrame(Number(params.get('t') || 0)); return true; });
  if (!params.has('render')) {
    const fit = () => { stageScale = Math.min(innerWidth / 1920, innerHeight / 1080); const st = $('#stage'); st.style.transformOrigin = '0 0'; st.style.transform = `scale(${stageScale})`; document.documentElement.style.overflow = 'hidden'; document.body.style.width = '100vw'; document.body.style.height = '100vh'; };
    fit(); addEventListener('resize', fit);
    if (params.has('t')) window.__ready.then(() => renderFrame(Number(params.get('t'))));
    else { const t0 = performance.now(); const loop = (now) => { renderFrame(((now - t0) / 1000) % TL.total); requestAnimationFrame(loop); }; window.__ready.then(() => requestAnimationFrame(loop)); }
  }
})();
