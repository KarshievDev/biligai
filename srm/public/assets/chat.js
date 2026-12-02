/* Guruh chati (Telegram split-pane): guruhlar ro'yxati, qidiruv, jonli almashish, polling, fayl/rasm/video, ovoz va video xabarlar. */
(function () {
  const app = document.getElementById('tgApp');
  const root = document.getElementById('chat');
  if (!app || !root) return;

  const PREFIX = app.dataset.prefix || '/teacher';
  const ME = Number(app.dataset.me);
  const CAN_MODERATE = app.dataset.canModerate === '1';
  const TZ = document.querySelector('meta[name="tz"]')?.content || 'Asia/Tashkent';
  const $ = (id) => document.getElementById(id);
  const { esc } = App;

  const list = $('chatList'), body = $('chatBody'), text = $('chatText'), form = $('chatForm');
  const pendingBox = $('chatPending'), tgList = $('tgList'), searchInput = $('tgSearch');
  const searchClear = $('tgSearchClear'), placeholder = $('tgPlaceholder'), infoPane = $('tgInfoPane');
  const scrollBtn = $('chatScrollDown'), lightbox = $('tgLightbox'), lbImg = $('tgLbImg');
  const MAX_BYTES = 50 * 1024 * 1024;

  let currentGid = Number(app.dataset.active || 0);
  let lastId = 0, firstId = 0, sending = false, loadSeq = 0;
  let blobUrls = [];
  const seen = new Set();
  const pending = []; // {file, kind, durationSec}
  let lastDay = null;
  let activeFilter = 'all';

  /* ---------- yordamchi funksiyalar ---------- */
  const PALETTE = [
    ['#e17076', '#ff885e', '#ff516a'],
    ['#faa774', '#ffcd6a', '#ffa85c'],
    ['#a695e7', '#82b1ff', '#665fff'],
    ['#7bc862', '#a0de7e', '#54cb68'],
    ['#6ec9cb', '#53edd6', '#28c9b7'],
    ['#65aadd', '#6ccdfa', '#2a9ef1'],
    ['#ee7aae', '#e57ad0', '#d669ed'],
  ];
  const NAME_COLORS = ['#e17076', '#d9822b', '#8e6fd8', '#3d9c4b', '#2a9fa1', '#3390ec', '#cc4f9d'];
  const pal = (id) => Math.abs(Number(id)) % PALETTE.length;
  const initial = (n) => (String(n || '?').trim()[0] || '?').toUpperCase();
  const fmtSize = (n) => n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
  const day = (iso) => new Date(iso).toLocaleDateString('uz-UZ', { day: 'numeric', month: 'long', timeZone: TZ });

  function fmtDialogTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return '';
    const now = new Date();
    const sameDay = d.toLocaleDateString('en-CA', { timeZone: TZ }) === now.toLocaleDateString('en-CA', { timeZone: TZ });
    if (sameDay) return d.toLocaleTimeString('uz-UZ', { hour: '2-digit', minute: '2-digit', timeZone: TZ });
    const diffDays = Math.floor((now - d) / 86400000);
    if (diffDays < 7) return d.toLocaleDateString('uz-UZ', { weekday: 'short', timeZone: TZ });
    return d.toLocaleDateString('uz-UZ', { day: '2-digit', month: '2-digit', year: '2-digit', timeZone: TZ });
  }

  function applyAvaColor(el, id) {
    if (!el) return;
    const c = PALETTE[pal(id)];
    el.style.setProperty('--ava1', c[1]);
    el.style.setProperty('--ava2', c[2]);
  }

  function avaHtml(s, cls = 'sm') {
    const c = PALETTE[pal(s.id)];
    return '<div class="tg-ava ' + cls + '" style="--ava1:' + c[1] + ';--ava2:' + c[2] + '" title="' + esc(s.name) + '">' + esc(initial(s.name)) + '</div>';
  }

  const TICK = '<svg width="17" height="11" viewBox="0 0 17 11" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 5.8 4.2 9 10.5 1.8"/><path d="M6.4 8.4 7.1 9 13.5 1.8"/></svg>';

  /* ---------- chap panel: qidiruv, filtr, vaqtlar, jonli yangilash ---------- */
  function refreshTimes() {
    tgList.querySelectorAll('.tg-item-time[data-iso]').forEach((el) => {
      el.textContent = fmtDialogTime(el.dataset.iso);
    });
  }

  function updateTotalUnread() {
    let total = 0;
    tgList.querySelectorAll('.tg-item').forEach((el) => {
      total += Number(el.dataset.unread || 0);
    });
    const badge = $('tgUnreadTotal');
    if (badge) {
      badge.textContent = total;
      badge.hidden = total <= 0;
    }
  }

  function applyListFilter() {
    const q = (searchInput?.value || '').trim().toLowerCase();
    if (searchClear) searchClear.hidden = !q;
    let shown = 0;
    tgList.querySelectorAll('.tg-item').forEach((el) => {
      const name = (el.dataset.name || '').toLowerCase();
      const subj = (el.dataset.subj || '').toLowerCase();
      const last = (el.querySelector('.tg-item-last')?.textContent || '').toLowerCase();
      const unread = Number(el.dataset.unread || 0);
      const matchQuery = !q || name.includes(q) || subj.includes(q) || last.includes(q);
      const matchTab = activeFilter === 'all' || unread > 0;
      const vis = matchQuery && matchTab;
      el.hidden = !vis;
      if (vis) shown++;
    });
    const emptyEl = $('tgListEmpty');
    if (emptyEl) {
      emptyEl.hidden = shown > 0;
      emptyEl.textContent = activeFilter === 'unread' && !q ? "O'qilmagan xabarlar yo'q" : 'Mos chat topilmadi';
    }
  }

  function syncSidebarItem(gid, { last, lastSender, lastAt, unread }) {
    const item = tgList.querySelector('.tg-item[data-gid="' + gid + '"]');
    if (!item) return;
    if (last !== undefined) {
      const lastEl = item.querySelector('.tg-item-last');
      if (lastEl) {
        if (last) {
          lastEl.innerHTML = (lastSender ? '<span class="tg-sender">' + esc(lastSender) + ':</span> ' : '') + esc(last);
        } else {
          lastEl.innerHTML = '<span class="tg-muted-sub">' + esc(item.dataset.subj || '') + ' · ' + esc(item.dataset.members || '0') + " a'zo</span>";
        }
      }
    }
    if (lastAt !== undefined) {
      const tEl = item.querySelector('.tg-item-time');
      if (tEl) { tEl.dataset.iso = lastAt || ''; tEl.textContent = fmtDialogTime(lastAt); }
    }
    if (unread !== undefined) {
      const val = Number(gid) === currentGid ? 0 : Number(unread);
      item.dataset.unread = String(val);
      let badge = item.querySelector('.tg-unread');
      if (val > 0) {
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'tg-unread';
          item.querySelector('.tg-item-bottom')?.appendChild(badge);
        }
        badge.textContent = String(val);
      } else if (badge) {
        badge.remove();
      }
      updateTotalUnread();
    }
  }

  async function pollGroups() {
    if (document.hidden) return;
    try {
      const groups = await App.api('/chat/groups');
      if (!Array.isArray(groups)) return;
      const emptyEl = $('tgListEmpty');
      groups.forEach((g) => {
        const item = tgList.querySelector('.tg-item[data-gid="' + g.id + '"]');
        if (!item) return;
        item.dataset.name = g.name;
        item.dataset.subj = g.subject;
        item.dataset.members = String(g.members);
        const nameEl = item.querySelector('.tg-item-name');
        if (nameEl) nameEl.textContent = g.name;
        syncSidebarItem(g.id, g);
        tgList.insertBefore(item, emptyEl || null);
      });
      applyListFilter();
    } catch (_) { /* keyingi urinishda */ }
  }

  /* ---------- media va xabarlarni chizish ---------- */
  async function mediaUrl(fileId) {
    const base = document.querySelector('meta[name="api-base"]').content;
    const token = document.querySelector('meta[name="api-token"]').content;
    const r = await fetch(base + '/files/' + fileId, { headers: { Authorization: 'Bearer ' + token } });
    if (!r.ok) throw new Error("Faylni yuklab bo'lmadi");
    const url = URL.createObjectURL(await r.blob());
    blobUrls.push(url);
    return url;
  }

  function mediaHtml(m) {
    const f = m.file;
    if (!f) return '';
    if (m.kind === 'IMAGE') return '<div class="msg-media"><img data-file="' + f.id + '" alt="' + esc(f.name) + '" loading="lazy"></div>';
    if (m.kind === 'VIDEO') return '<div class="msg-media"><video data-file="' + f.id + '" controls preload="none" playsinline></video></div>';
    if (m.kind === 'AUDIO') return '<div class="msg-audio"><audio data-file="' + f.id + '" controls preload="none"></audio></div>';
    return '<a class="msg-file" href="#" data-dl="' + f.id + '" data-name="' + esc(f.name) + '"><span class="fic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg></span><div><span>' + esc(f.name) + '</span><small>' + fmtSize(f.sizeBytes) + '</small></div></a>';
  }

  function render(m) {
    if (seen.has(m.id)) return null;
    seen.add(m.id);
    const mine = m.sender.id === ME;
    const el = document.createElement('div');
    el.className = 'msg ' + (mine ? 'mine' : 'other') + (!m.deleted && m.file && !m.body && (m.kind === 'IMAGE' || m.kind === 'VIDEO') ? ' media-only' : '');
    el.dataset.id = m.id;
    el.dataset.sender = m.sender.id;
    el.dataset.created = m.createdAt;
    el.__sender = m.sender;
    const canDel = !m.deleted && (mine || CAN_MODERATE);
    let inner = '';
    if (!mine) inner += '<div class="msg-name" style="--nm:' + NAME_COLORS[pal(m.sender.id)] + '">' + esc(m.sender.name) + (m.sender.role === 'TEACHER' ? ' <span class="role">ustoz</span>' : '') + '</div>';
    if (m.deleted) inner += '<div class="msg-del">Xabar o\'chirildi</div>';
    else {
      inner += mediaHtml(m);
      if (m.body) inner += '<div class="msg-text">' + esc(m.body) + '</div>';
      else if (!m.file) inner += '<div class="msg-tail"></div>';
    }
    inner += '<div class="msg-meta">' + (canDel ? '<button type="button" class="msg-x" data-del="' + m.id + '" title="O\'chirish">×</button>' : '') + App.time(m.createdAt) + (mine ? '<span class="tick">' + TICK + '</span>' : '') + '</div>';
    el.innerHTML = (mine ? '' : '<div class="ava-slot"></div>') + '<div class="bubble">' + inner + '</div>';
    hydrate(el);
    return el;
  }

  function regroup() {
    const msgs = [...list.querySelectorAll('.msg')];
    msgs.forEach((el, i) => {
      const prev = msgs[i - 1], next = msgs[i + 1];
      const same = (a, b) => a && b && a.dataset.sender === b.dataset.sender && a.nextElementSibling === b && b.previousElementSibling === a;
      const first = !same(prev, el), last = !same(el, next);
      el.classList.toggle('first', first);
      el.classList.toggle('last', last);
      const slot = el.querySelector('.ava-slot');
      if (slot) slot.innerHTML = last ? avaHtml(el.__sender) : '';
    });
  }

  function hydrate(el) {
    el.querySelectorAll('[data-file]').forEach(async (n) => {
      try { n.src = await mediaUrl(n.dataset.file); } catch (_) { n.replaceWith(Object.assign(document.createElement('span'), { className: 'muted', textContent: 'Yuklanmadi' })); }
    });
  }

  function dayDivider(iso) {
    const d = day(iso);
    if (d === lastDay) return null;
    lastDay = d;
    const el = document.createElement('div');
    el.className = 'chat-day';
    el.innerHTML = '<span>' + esc(d) + '</span>';
    return el;
  }

  function updateScrollBtn() {
    if (!scrollBtn) return;
    const dist = body.scrollHeight - body.scrollTop - body.clientHeight;
    scrollBtn.style.display = dist > 180 ? 'inline-flex' : 'none';
  }

  function append(msgs) {
    const atBottom = body.scrollHeight - body.scrollTop - body.clientHeight < 120;
    msgs.forEach((m) => {
      const el = render(m);
      if (!el) return;
      const dd = dayDivider(m.createdAt);
      if (dd) list.appendChild(dd);
      list.appendChild(el);
      lastId = Math.max(lastId, m.id);
      firstId = firstId ? Math.min(firstId, m.id) : m.id;
    });
    regroup();
    $('chatEmpty').style.display = list.children.length ? 'none' : 'block';
    if (atBottom || msgs.some((m) => m.sender.id === ME)) body.scrollTop = body.scrollHeight;
    updateScrollBtn();
  }

  /* ---------- a'zolar paneli ---------- */
  function renderMembers(members) {
    const box = $('tgMembersList');
    if (!box || !Array.isArray(members)) return;
    $('infoMemberCount').textContent = String(members.length);
    box.innerHTML = members.map((m) =>
      '<div class="tg-member">' +
        avaHtml(m, 'sm') +
        '<div class="tg-member-meta">' +
          '<div class="tg-member-name">' + esc(m.name) + (m.id === ME ? ' <span class="tg-you">(siz)</span>' : '') + '</div>' +
          '<div class="tg-member-role">' + (m.role === 'TEACHER' ? "O'qituvchi" : "O'quvchi") + '</div>' +
        '</div>' +
      '</div>'
    ).join('');
  }

  function setInfoOpen(open) {
    if (!infoPane) return;
    infoPane.hidden = !open;
    app.classList.toggle('show-info', open);
  }

  /* ---------- guruhni ochish / yopish ---------- */
  function clearActiveChatState() {
    stopRec(true);
    blobUrls.forEach((u) => URL.revokeObjectURL(u));
    blobUrls = [];
    seen.clear();
    pending.splice(0);
    renderPending();
    lastId = 0;
    firstId = 0;
    lastDay = null;
    list.innerHTML = '';
    $('chatMore').style.display = 'none';
    $('chatEmpty').style.display = 'none';
    text.value = '';
    autosize();
  }

  async function loadInitial(gid, seq) {
    const [msgRes, memRes] = await Promise.all([
      App.api('/chat/groups/' + gid + '/messages?limit=50'),
      App.api('/chat/groups/' + gid + '/members').catch(() => null),
    ]);
    if (seq !== loadSeq || gid !== currentGid) return;
    append(msgRes.messages);
    $('chatMore').style.display = msgRes.hasMore ? 'block' : 'none';
    body.scrollTop = body.scrollHeight;
    updateScrollBtn();
    markRead();
    if (Array.isArray(memRes)) {
      renderMembers(memRes);
      const item = tgList.querySelector('.tg-item[data-gid="' + gid + '"]');
      const subj = item?.dataset.subj || '';
      $('chatMembers').textContent = memRes.length + " a'zo" + (subj ? ' · ' + subj : '');
      $('infoSub').textContent = (subj ? subj + ' · ' : '') + memRes.length + " a'zo";
    }
  }

  async function openGroup(gid, pushUrl = true) {
    gid = Number(gid);
    if (!gid) {
      currentGid = 0;
      loadSeq++;
      clearActiveChatState();
      tgList.querySelectorAll('.tg-item').forEach((el) => el.classList.remove('active'));
      app.classList.remove('in-chat');
      setInfoOpen(false);
      root.hidden = true;
      if (placeholder) placeholder.hidden = false;
      if (pushUrl) history.pushState({ gid: 0 }, '', PREFIX + '/chat');
      return;
    }

    const item = tgList.querySelector('.tg-item[data-gid="' + gid + '"]');
    const name = item?.dataset.name || $('chatTitle')?.textContent || 'Guruh chati';
    const subj = item?.dataset.subj || '';
    const membersCnt = item?.dataset.members || '';

    app.classList.add('in-chat');
    if (placeholder) placeholder.hidden = true;
    root.hidden = false;

    if (gid === currentGid && list.dataset.loadedFor === String(gid)) {
      text.focus();
      return;
    }

    currentGid = gid;
    root.dataset.group = String(gid);
    const seq = ++loadSeq;
    clearActiveChatState();
    list.dataset.loadedFor = String(gid);

    tgList.querySelectorAll('.tg-item').forEach((el) => el.classList.toggle('active', Number(el.dataset.gid) === gid));
    syncSidebarItem(gid, { unread: 0 });

    $('chatTitle').textContent = name;
    $('chatAva').textContent = initial(name);
    applyAvaColor($('chatAva'), gid);
    $('chatMembers').textContent = (membersCnt ? membersCnt + " a'zo" : '') + (subj ? (membersCnt ? ' · ' : '') + subj : '');

    $('infoName').textContent = name;
    $('infoAva').textContent = initial(name);
    applyAvaColor($('infoAva'), gid);
    $('infoSub').textContent = (subj ? subj + ' · ' : '') + (membersCnt ? membersCnt + " a'zo" : '');
    $('tgMembersList').innerHTML = '<div class="muted" style="padding:12px 0;text-align:center">Yuklanmoqda…</div>';

    const grpLink = $('btnGroupLink');
    if (grpLink) grpLink.href = '/teacher/groups/' + gid;

    document.title = name + ' — Guruh chatlari — BiligAI';
    if (pushUrl) history.pushState({ gid }, '', PREFIX + '/groups/' + gid + '/chat');

    try {
      await loadInitial(gid, seq);
      if (window.innerWidth > 860) text.focus();
    } catch (e) {
      if (seq === loadSeq) App.toast(e.message || "Chatni yuklab bo'lmadi", 'err');
    }
  }

  async function loadOlder() {
    if (!currentGid || !firstId) return;
    const prevH = body.scrollHeight;
    const seq = loadSeq;
    const r = await App.api('/chat/groups/' + currentGid + '/messages?limit=50&beforeId=' + firstId);
    if (seq !== loadSeq) return;
    const frag = document.createDocumentFragment();
    let d = null;
    r.messages.forEach((m) => {
      const el = render(m);
      if (!el) return;
      const dayStr = day(m.createdAt);
      if (dayStr !== d) { const dv = document.createElement('div'); dv.className = 'chat-day'; dv.innerHTML = '<span>' + esc(dayStr) + '</span>'; frag.appendChild(dv); d = dayStr; }
      frag.appendChild(el);
      firstId = Math.min(firstId, m.id);
    });
    list.insertBefore(frag, list.firstChild);
    regroup();
    body.scrollTop = body.scrollHeight - prevH;
    $('chatMore').style.display = r.hasMore ? 'block' : 'none';
  }

  let readTimer = null;
  function markRead() {
    const gid = currentGid;
    if (!gid) return;
    clearTimeout(readTimer);
    readTimer = setTimeout(() => App.api('/chat/groups/' + gid + '/read', { method: 'POST' }).catch(() => {}), 350);
  }

  async function poll() {
    if (document.hidden || !currentGid) return;
    const gid = currentGid;
    const seq = loadSeq;
    try {
      const r = await App.api('/chat/groups/' + gid + '/messages?afterId=' + lastId + '&limit=100');
      if (seq !== loadSeq || gid !== currentGid) return;
      if (r.messages.length) {
        append(r.messages);
        if (r.messages.some((m) => m.sender.id !== ME)) markRead();
        const lastMsg = r.messages[r.messages.length - 1];
        syncSidebarItem(gid, {
          last: lastMsg.deleted ? "Xabar o'chirildi" : previewOf(lastMsg),
          lastSender: lastMsg.deleted ? null : (lastMsg.sender.id === ME ? 'Siz' : lastMsg.sender.name),
          lastAt: lastMsg.createdAt,
          unread: 0,
        });
      }
    } catch (_) { /* keyingi urinishda */ }
  }

  function previewOf(m) {
    if (m.kind === 'IMAGE') return '📷 Rasm';
    if (m.kind === 'VIDEO') return '🎬 Video';
    if (m.kind === 'AUDIO') return '🎤 Ovozli xabar';
    if (m.kind === 'FILE') return '📎 Fayl';
    return String(m.body || '').slice(0, 60);
  }

  /* ---------- yuborish ---------- */
  function renderPending() {
    pendingBox.style.display = pending.length ? 'flex' : 'none';
    form.classList.toggle('has-text', !!text.value.trim() || pending.length > 0);
    pendingBox.innerHTML = pending.map((p, i) =>
      '<span class="pend"><span>' + esc(p.file.name) + ' <small>' + fmtSize(p.file.size) + '</small></span><button type="button" data-rm="' + i + '" aria-label="Olib tashlash">×</button></span>').join('');
  }

  async function uploadFile(p) {
    const fd = new FormData();
    fd.append('file', p.file, p.file.name);
    fd.append('purpose', 'CHAT');
    return App.api('/files', { form: fd });
  }

  async function sendAll() {
    if (sending || !currentGid) return;
    const msg = text.value.trim();
    if (!msg && !pending.length) { startRec('AUDIO'); return; }
    const gid = currentGid;
    sending = true;
    $('btnSend').disabled = true;
    try {
      const files = pending.splice(0);
      renderPending();
      let sentLast = null;
      for (let i = 0; i < files.length; i++) {
        const up = await uploadFile(files[i]);
        const last = i === files.length - 1;
        sentLast = await App.api('/chat/groups/' + gid + '/messages', {
          body: {
            fileId: up.id,
            body: last && msg ? msg : null,
            kind: files[i].kind || undefined,
            durationSec: files[i].durationSec ?? undefined,
          },
        });
        if (gid === currentGid) append([sentLast]);
      }
      if (!files.length) {
        sentLast = await App.api('/chat/groups/' + gid + '/messages', { body: { body: msg } });
        if (gid === currentGid) append([sentLast]);
      }
      if (sentLast) {
        syncSidebarItem(gid, { last: previewOf(sentLast), lastSender: 'Siz', lastAt: sentLast.createdAt, unread: 0 });
        const item = tgList.querySelector('.tg-item[data-gid="' + gid + '"]');
        if (item && tgList.firstElementChild !== item) tgList.insertBefore(item, tgList.firstElementChild);
      }
      text.value = '';
      autosize();
    } catch (e) {
      App.toast(e.message || "Yuborib bo'lmadi", 'err');
    } finally {
      sending = false;
      $('btnSend').disabled = false;
      text.focus();
    }
  }

  function addFiles(files, extra) {
    for (const f of files) {
      if (f.size > MAX_BYTES) { App.toast('«' + f.name + '» 50 MB dan katta', 'err'); continue; }
      pending.push(Object.assign({ file: f }, extra || {}));
    }
    renderPending();
  }

  /* ---------- ovoz / video yozish ---------- */
  let rec = null;

  async function startRec(kind) {
    if (rec || !currentGid) return;
    if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { App.toast("Brauzeringiz yozishni qo'llamaydi", 'err'); return; }
    let stream;
    try {
      stream = await navigator.mediaDevices.getUserMedia(kind === 'VIDEO' ? { audio: true, video: { width: 640, height: 480 } } : { audio: true });
    } catch (_) { App.toast('Mikrofon/kameraga ruxsat berilmadi', 'err'); return; }
    const mr = new MediaRecorder(stream);
    rec = { mr, chunks: [], stream, kind, t0: Date.now(), timer: null, cancelled: false };
    mr.ondataavailable = (e) => e.data.size && rec.chunks.push(e.data);
    mr.onstop = finishRec;
    mr.start(1000);
    const pv = $('recPreview');
    pv.style.display = kind === 'VIDEO' ? 'block' : 'none';
    if (kind === 'VIDEO') { pv.srcObject = stream; pv.play().catch(() => {}); }
    $('recLabel').textContent = kind === 'VIDEO' ? 'Video yozilmoqda…' : 'Ovoz yozilmoqda…';
    $('chatRec').style.display = 'flex';
    rec.timer = setInterval(() => {
      const s = Math.floor((Date.now() - rec.t0) / 1000);
      $('recTime').textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
      if (s >= 300) $('recStop').click();
    }, 250);
  }

  function stopRec(cancel) {
    if (!rec) return;
    rec.cancelled = !!cancel;
    clearInterval(rec.timer);
    if (rec.mr.state !== 'inactive') rec.mr.stop(); else finishRec();
  }

  function finishRec() {
    const r = rec;
    if (!r) return;
    rec = null;
    r.stream.getTracks().forEach((t) => t.stop());
    $('recPreview').srcObject = null;
    $('chatRec').style.display = 'none';
    $('recTime').textContent = '0:00';
    if (r.cancelled || !r.chunks.length) return;
    const mime = r.mr.mimeType || (r.kind === 'VIDEO' ? 'video/webm' : 'audio/webm');
    const ext = mime.includes('mp4') ? 'mp4' : mime.includes('ogg') ? 'ogg' : 'webm';
    const blob = new Blob(r.chunks, { type: mime });
    const file = new File([blob], (r.kind === 'VIDEO' ? 'video-xabar.' : 'ovozli-xabar.') + ext, { type: mime });
    pending.push({ file, kind: r.kind, durationSec: Math.round((Date.now() - r.t0) / 1000) });
    renderPending();
    sendAll();
  }

  /* ---------- hodisalar ---------- */
  function toggleSend() { form.classList.toggle('has-text', !!text.value.trim() || pending.length > 0); }
  function autosize() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 140) + 'px'; toggleSend(); }
  text.addEventListener('input', autosize);
  text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendAll(); } });
  form.addEventListener('submit', (e) => { e.preventDefault(); sendAll(); });
  $('btnAttach').addEventListener('click', () => $('chatFile').click());
  $('chatFile').addEventListener('change', (e) => { addFiles([...e.target.files]); e.target.value = ''; });
  $('btnVideo').addEventListener('click', () => startRec('VIDEO'));
  $('recStop').addEventListener('click', () => stopRec(false));
  $('recCancel').addEventListener('click', () => stopRec(true));
  $('chatMoreBtn').addEventListener('click', () => loadOlder().catch((e) => App.toast(e.message, 'err')));

  body.addEventListener('scroll', updateScrollBtn);
  scrollBtn?.addEventListener('click', () => body.scrollTo({ top: body.scrollHeight, behavior: 'smooth' }));

  pendingBox.addEventListener('click', (e) => {
    const i = e.target.closest('[data-rm]')?.dataset.rm;
    if (i !== undefined) { pending.splice(Number(i), 1); renderPending(); }
  });

  text.addEventListener('paste', (e) => { const fs = [...(e.clipboardData?.files || [])]; if (fs.length) { e.preventDefault(); addFiles(fs); } });
  root.addEventListener('dragover', (e) => e.preventDefault());
  root.addEventListener('drop', (e) => { e.preventDefault(); addFiles([...(e.dataTransfer?.files || [])]); });

  list.addEventListener('click', async (e) => {
    const img = e.target.closest('.msg-media img');
    if (img && img.src && lightbox && lbImg) {
      lbImg.src = img.src;
      lbImg.alt = img.alt || '';
      lightbox.hidden = false;
      return;
    }
    const del = e.target.closest('[data-del]');
    if (del) {
      if (!(await App.confirm({ title: "Xabarni o'chirish", message: "Xabar hamma uchun o'chiriladi.", confirmText: "O'chirish", danger: true }))) return;
      try {
        await App.api('/chat/groups/' + currentGid + '/messages/' + del.dataset.del, { method: 'DELETE' });
        const el = del.closest('.msg');
        el.querySelector('.bubble').innerHTML = '<div class="msg-del">Xabar o\'chirildi</div>';
      } catch (err) { App.toast(err.message, 'err'); }
      return;
    }
    const dl = e.target.closest('[data-dl]');
    if (dl) {
      e.preventDefault();
      try {
        const a = document.createElement('a');
        a.href = await mediaUrl(dl.dataset.dl);
        a.download = dl.dataset.name || 'fayl';
        document.body.appendChild(a); a.click(); a.remove();
      } catch (err) { App.toast(err.message, 'err'); }
    }
  });

  /* Lightbox yopish */
  $('tgLbClose')?.addEventListener('click', () => { if (lightbox) lightbox.hidden = true; });
  lightbox?.addEventListener('click', (e) => { if (e.target === lightbox) lightbox.hidden = true; });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && lightbox && !lightbox.hidden) lightbox.hidden = true;
  });

  /* Guruhlar ro'yxatini bosish, orqaga qaytish, qidiruv, filtr */
  tgList.addEventListener('click', (e) => {
    const item = e.target.closest('.tg-item');
    if (!item || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    openGroup(Number(item.dataset.gid), true);
  });

  $('tgBackBtn')?.addEventListener('click', () => openGroup(0, true));

  searchInput?.addEventListener('input', applyListFilter);
  searchClear?.addEventListener('click', () => {
    searchInput.value = '';
    applyListFilter();
    searchInput.focus();
  });

  document.querySelectorAll('.tg-tab[data-filter]').forEach((btn) => {
    btn.addEventListener('click', () => {
      activeFilter = btn.dataset.filter;
      document.querySelectorAll('.tg-tab[data-filter]').forEach((b) => {
        const on = b === btn;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      applyListFilter();
    });
  });

  /* A'zolar yon paneli */
  const toggleInfo = () => setInfoOpen(infoPane.hidden);
  $('btnMembers')?.addEventListener('click', toggleInfo);
  $('chatInfoTrigger')?.addEventListener('click', toggleInfo);
  $('chatInfoTrigger')?.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggleInfo(); } });
  $('btnCloseInfo')?.addEventListener('click', () => setInfoOpen(false));

  window.addEventListener('popstate', () => {
    const m = location.pathname.match(/\/groups\/(\d+)\/chat$/);
    openGroup(m ? Number(m[1]) : 0, false);
  });

  window.addEventListener('beforeunload', () => {
    blobUrls.forEach((u) => URL.revokeObjectURL(u));
    rec?.stream.getTracks().forEach((t) => t.stop());
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) { poll(); pollGroups(); }
  });

  /* Boshlang'ich holat */
  refreshTimes();
  if (currentGid) {
    applyAvaColor($('chatAva'), currentGid);
    applyAvaColor($('infoAva'), currentGid);
    try {
      const initMembers = JSON.parse(app.dataset.initialMembers || '[]');
      if (Array.isArray(initMembers) && initMembers.length) renderMembers(initMembers);
    } catch (_) {}
    list.dataset.loadedFor = String(currentGid);
    const seq = ++loadSeq;
    loadInitial(currentGid, seq).catch((e) => App.toast(e.message || "Chatni yuklab bo'lmadi", 'err'));
  }

  setInterval(poll, 3000);
  setInterval(pollGroups, 5000);
})();
