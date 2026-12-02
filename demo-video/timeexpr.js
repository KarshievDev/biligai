// Node va brauzer uchun umumiy: sahna ichidagi vaqt ifodasini soniyaga aylantiradi.
(function (root) {
  function resolveAt(expr, scene) {
    if (typeof expr === 'number') return expr;
    const m = /^([@#])(\w+)(\$|\*([\d.]+))?([+-][\d.]+)?$/.exec(String(expr).trim());
    if (!m) {
      const n = Number(expr);
      if (Number.isFinite(n)) return n;
      throw new Error('Vaqt ifodasi noto\'g\'ri: ' + expr);
    }
    const [, kind, name, mod, frac, off] = m;
    let t;
    if (kind === '@') {
      const c = scene.cues[name];
      if (!c) throw new Error('Cue topilmadi: ' + name + ' (' + scene.id + ')');
      t = c.start;
      if (mod === '$') t = c.start + c.dur;
      else if (frac) t = c.start + c.dur * Number(frac);
    } else {
      if (!(name in scene.events)) throw new Error('Hodisa topilmadi: ' + name + ' (' + scene.id + ')');
      t = scene.events[name];
    }
    return t + (off ? Number(off) : 0);
  }
  root.resolveAt = resolveAt;
})(typeof globalThis !== 'undefined' ? globalThis : window);
