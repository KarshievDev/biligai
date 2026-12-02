/* BiligAI veb-panel yordamchilari: API, vaqt, tema, modal, toast, drawer. */
(function () {
  const meta = (n) => document.querySelector('meta[name="' + n + '"]')?.content || '';
  const BASE = meta('api-base');
  const TOKEN = meta('api-token');
  const TZ = meta('tz') || 'Asia/Tashkent';

  function ensureToastStack() {
    let el = document.getElementById('toast-stack');
    if (!el) {
      el = document.createElement('div');
      el.id = 'toast-stack';
      el.className = 'toast-stack';
      document.body.appendChild(el);
    }
    return el;
  }

  function ensureModal() {
    let el = document.getElementById('app-modal');
    if (!el) {
      el = document.createElement('div');
      el.id = 'app-modal';
      el.className = 'modal-overlay';
      el.innerHTML = '<div class="modal-box" role="dialog" aria-modal="true"><div class="modal-head"><h3 class="modal-title"></h3><button type="button" class="icon-btn" data-m-close aria-label="Yopish">&times;</button></div><div class="modal-body"></div><div class="modal-foot"></div></div>';
      document.body.appendChild(el);
    }
    return el;
  }

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  window.App = {
    esc,
    time(iso) { return iso ? new Date(iso).toLocaleTimeString('uz-UZ', { hour: '2-digit', minute: '2-digit', timeZone: TZ }) : '—'; },
    async api(path, opts = {}) {
      const headers = { Accept: 'application/json', Authorization: 'Bearer ' + TOKEN };
      let body;
      if (opts.form) body = opts.form;
      else if (opts.body !== undefined) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(opts.body); }
      const r = await fetch(BASE + path, { method: opts.method || (body ? 'POST' : 'GET'), headers, body });
      if (r.status === 401) { location.href = '/login'; throw new Error('Sessiya tugadi'); }
      const text = await r.text();
      const data = text ? JSON.parse(text) : null;
      if (!r.ok) {
        const msg = data?.error?.message || data?.message || r.statusText;
        throw new Error(msg);
      }
      return data;
    },
    badge(cls, text) { return '<span class="badge ' + cls + '">' + esc(text) + '</span>'; },
    attendance(s) {
      return { PRESENT: App.badge('green', 'Keldi'), LATE: App.badge('amber', 'Kechikdi'), ABSENT: App.badge('red', 'Kelmadi') }[s] || App.badge('', 'Belgilanmagan');
    },
    lock(s) {
      return { LOCKED: App.badge('green', 'Bloklangan'), PENDING: App.badge('amber', 'Kutilmoqda'), UNLOCKED: App.badge('blue', 'Ochilgan'), FAILED: App.badge('red', 'Bloklanmadi') }[s] || App.badge('', 'Skaner qilmagan');
    },
    mode(m) {
      if (!m) return '—';
      const label = { ANDROID_DEVICE_OWNER: "To'liq (Device Owner)", IOS_MDM_SINGLE_APP: "To'liq (MDM)", ANDROID_ACCESSIBILITY: 'Qisman (Accessibility)', IOS_SCREENTIME: 'Qisman (Screen Time)', NONE: "Bloklash yo'q" }[m] || m;
      const tone = m === 'ANDROID_DEVICE_OWNER' || m === 'IOS_MDM_SINGLE_APP' ? 'green' : m === 'NONE' ? 'red' : 'amber';
      return App.badge(tone, label);
    },
    mmss(ms) { ms = Math.max(0, ms); return Math.floor(ms / 60000) + ':' + String(Math.floor((ms % 60000) / 1000)).padStart(2, '0'); },

    toast(message, tone = 'ok') {
      const stack = ensureToastStack();
      const t = document.createElement('div');
      t.className = 'toast ' + tone;
      t.textContent = message;
      stack.appendChild(t);
      setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .2s'; setTimeout(() => t.remove(), 220); }, 3200);
    },

    confirm({ title = 'Tasdiqlash', message = '', confirmText = 'Tasdiqlash', cancelText = 'Bekor qilish', danger = false } = {}) {
      return new Promise((resolve) => {
        const m = ensureModal();
        m.querySelector('.modal-title').textContent = title;
        m.querySelector('.modal-body').innerHTML = '<p class="muted" style="margin:0;font-size:14px;color:var(--text-2)">' + esc(message) + '</p>';
        m.querySelector('.modal-foot').innerHTML =
          '<button type="button" class="btn ghost" data-m-cancel>' + esc(cancelText) + '</button>' +
          '<button type="button" class="btn ' + (danger ? 'danger' : '') + '" data-m-ok>' + esc(confirmText) + '</button>';
        const close = (val) => { m.classList.remove('on'); cleanup(); resolve(val); };
        const onKey = (e) => { if (e.key === 'Escape') close(false); };
        const cleanup = () => document.removeEventListener('keydown', onKey);
        m.querySelector('[data-m-close]').onclick = () => close(false);
        m.querySelector('[data-m-cancel]').onclick = () => close(false);
        m.querySelector('[data-m-ok]').onclick = () => close(true);
        m.onclick = (e) => { if (e.target === m) close(false); };
        document.addEventListener('keydown', onKey);
        m.classList.add('on');
        m.querySelector('[data-m-ok]').focus();
      });
    },

    prompt({ title = 'Sabab kiriting', message = '', label = 'Sabab', placeholder = 'Kamida 3 ta belgi…', minLength = 3, confirmText = 'Saqlash' } = {}) {
      return new Promise((resolve) => {
        const m = ensureModal();
        m.querySelector('.modal-title').textContent = title;
        m.querySelector('.modal-body').innerHTML =
          (message ? '<p class="muted" style="margin:0 0 12px;font-size:13.5px">' + esc(message) + '</p>' : '') +
          '<label>' + esc(label) + '<input type="text" data-m-input placeholder="' + esc(placeholder) + '" autocomplete="off"></label>' +
          '<div class="muted" data-m-err style="color:var(--red);margin-top:6px;display:none"></div>';
        m.querySelector('.modal-foot').innerHTML =
          '<button type="button" class="btn ghost" data-m-cancel>Bekor qilish</button>' +
          '<button type="button" class="btn" data-m-ok>' + esc(confirmText) + '</button>';
        const input = m.querySelector('[data-m-input]');
        const err = m.querySelector('[data-m-err]');
        const close = (val) => { m.classList.remove('on'); cleanup(); resolve(val); };
        const submit = () => {
          const val = input.value.trim();
          if (val.length < minLength) {
            err.textContent = 'Kamida ' + minLength + ' ta belgi kiriting.';
            err.style.display = 'block';
            input.focus();
            return;
          }
          close(val);
        };
        const onKey = (e) => { if (e.key === 'Escape') close(null); if (e.key === 'Enter') { e.preventDefault(); submit(); } };
        const cleanup = () => document.removeEventListener('keydown', onKey);
        m.querySelector('[data-m-close]').onclick = () => close(null);
        m.querySelector('[data-m-cancel]').onclick = () => close(null);
        m.querySelector('[data-m-ok]').onclick = submit;
        m.onclick = (e) => { if (e.target === m) close(null); };
        document.addEventListener('keydown', onKey);
        m.classList.add('on');
        setTimeout(() => input.focus(), 40);
      });
    },

    showCode({ title = 'Offline ochish kodi', subtitle = '', code = '', validMin = 5 } = {}) {
      const m = ensureModal();
      m.querySelector('.modal-title').textContent = title;
      m.querySelector('.modal-body').innerHTML =
        (subtitle ? '<p class="muted" style="margin:0 0 8px">' + esc(subtitle) + '</p>' : '') +
        '<div class="code-display">' + esc(code) + '</div>' +
        '<p class="muted" style="margin:0;text-align:center">Taxminan <b>' + esc(validMin) + ' daqiqa</b> amal qiladi.</p>';
      m.querySelector('.modal-foot').innerHTML =
        '<button type="button" class="btn ghost" data-m-copy>Nusxa olish</button>' +
        '<button type="button" class="btn" data-m-ok>Yopish</button>';
      const close = () => m.classList.remove('on');
      m.querySelector('[data-m-close]').onclick = close;
      m.querySelector('[data-m-ok]').onclick = close;
      m.querySelector('[data-m-copy]').onclick = async () => {
        try { await navigator.clipboard.writeText(code); App.toast('Kod nusxalandi'); } catch (_) { App.toast('Kod: ' + code); }
      };
      m.onclick = (e) => { if (e.target === m) close(); };
      m.classList.add('on');
    },
  };

  document.addEventListener('DOMContentLoaded', () => {
    // Tema: public/assets/theme.js boshqaradi ([data-theme-toggle])

    // Mobile Drawer
    const side = document.getElementById('side');
    const backdrop = document.getElementById('backdrop');
    const toggleSide = (open) => {
      side?.classList.toggle('open', open);
      backdrop?.classList.toggle('on', open);
    };
    document.getElementById('menuBtn')?.addEventListener('click', () => toggleSide(true));
    document.getElementById('sideClose')?.addEventListener('click', () => toggleSide(false));
    backdrop?.addEventListener('click', () => toggleSide(false));

    // Password reveal buttons
    document.querySelectorAll('[data-toggle-pass]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const input = btn.closest('.input-wrap')?.querySelector('input');
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('[data-eye]')?.style.setProperty('display', show ? 'none' : 'block');
        btn.querySelector('[data-eye-off]')?.style.setProperty('display', show ? 'block' : 'none');
      });
    });

    // Flash close buttons
    document.querySelectorAll('.flash-close').forEach((btn) => {
      btn.addEventListener('click', () => btn.closest('.flash')?.remove());
    });

    // Prevent double submit on standard forms
    document.querySelectorAll('form:not([data-no-lock])').forEach((form) => {
      form.addEventListener('submit', () => {
        const btn = form.querySelector('button[type="submit"], button:not([type])');
        if (btn && !btn.disabled) {
          btn.dataset.orig = btn.innerHTML;
          setTimeout(() => { btn.disabled = true; }, 10);
        }
      });
    });
  });
})();
