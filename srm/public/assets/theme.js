/* BiligAI tema tizimi: Yorug' / Qorong'u / Tizim. <head> da bloklovchi yuklanadi (miltillashsiz). */
(function () {
  var KEY = 'focus-theme', root = document.documentElement;
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var LABEL = { light: "Yorug' rejim", dark: "Qorong'u rejim", system: 'Tizim sozlamasi' };
  var BAR = { light: '#f3f5fa', dark: '#090d16' };

  function pref() {
    var v = null;
    try { v = localStorage.getItem(KEY); } catch (e) {}
    return v === 'light' || v === 'dark' ? v : 'system';
  }
  function resolve(p) { return p === 'system' ? (mq && mq.matches ? 'dark' : 'light') : p; }

  function sync() {
    var p = pref();
    var next = { light: 'dark', dark: 'system', system: 'light' }[p];
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
      b.setAttribute('title', LABEL[p] + " (keyingisi: " + LABEL[next] + ')');
      b.setAttribute('aria-label', 'Mavzu: ' + LABEL[p]);
    });
  }

  function apply(p, animate) {
    var t = resolve(p);
    if (animate && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
      root.classList.add('theme-anim');
      clearTimeout(apply._t);
      apply._t = setTimeout(function () { root.classList.remove('theme-anim'); }, 350);
    }
    root.setAttribute('data-theme', t);
    root.setAttribute('data-theme-pref', p);
    root.style.colorScheme = t;
    var m = document.querySelector('meta[name="theme-color"]');
    if (!m && document.head) { m = document.createElement('meta'); m.name = 'theme-color'; document.head.appendChild(m); }
    if (m) m.content = BAR[t];
    sync();
    try { document.dispatchEvent(new CustomEvent('themechange', { detail: { pref: p, theme: t } })); } catch (e) {}
  }

  function set(p) {
    try { if (p === 'system') localStorage.removeItem(KEY); else localStorage.setItem(KEY, p); } catch (e) {}
    apply(p, true);
  }
  function cycle() { set({ light: 'dark', dark: 'system', system: 'light' }[pref()]); }

  apply(pref(), false);

  if (mq) {
    var onChange = function () { if (pref() === 'system') apply('system', true); };
    if (mq.addEventListener) mq.addEventListener('change', onChange); else if (mq.addListener) mq.addListener(onChange);
  }
  window.addEventListener('storage', function (e) { if (e.key === KEY || e.key === null) apply(pref(), true); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-theme-toggle]');
    if (b) { e.preventDefault(); cycle(); }
  });
  document.addEventListener('DOMContentLoaded', sync);

  window.FocusTheme = { get: pref, set: set, cycle: cycle, resolved: function () { return resolve(pref()); } };
})();
