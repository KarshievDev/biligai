// 2-qadam: sound effektlar + fon musiqasi sintezi va ovoz bilan miks -> build/mix.wav
// Hammasi kodda yaratiladi (tashqi audio fayl yo'q, mualliflik huquqi muammosi yo'q).
import fs from 'node:fs';

const SR = 44100;
const TL = JSON.parse(fs.readFileSync('build/timeline.json', 'utf8'));
const TOTAL = TL.total + 0.5;
const N = Math.ceil(TOTAL * SR);

/* ---------- yordamchilar ---------- */
let seed = 12345;
const rnd = () => { seed = (seed * 1664525 + 1013904223) >>> 0; return seed / 4294967296; };
const noise = () => rnd() * 2 - 1;
const buf = (sec) => new Float32Array(Math.ceil(sec * SR));
const midi = (m) => 440 * Math.pow(2, (m - 69) / 12);

function svf(input, cutoffFn, q = 0.7, type = 'bp') {
  // Chamberlin state-variable filter, cutoff vaqt bo'yicha o'zgaradi
  const out = new Float32Array(input.length);
  let low = 0, band = 0;
  for (let i = 0; i < input.length; i++) {
    const fc = Math.min(cutoffFn(i / SR), SR / 6);
    const f = 2 * Math.sin(Math.PI * fc / SR);
    low += f * band;
    const high = input[i] - low - q * band;
    band += f * high;
    out[i] = type === 'lp' ? low : type === 'hp' ? high : band;
  }
  return out;
}
function reverb(x, mix = 0.3, size = 1) {
  const combs = [1557, 1617, 1491, 1422].map((d) => ({ d: Math.round(d * size), b: null, i: 0 }));
  const aps = [225, 556].map((d) => ({ d, b: new Float32Array(d), i: 0 }));
  combs.forEach((c) => (c.b = new Float32Array(c.d)));
  const out = new Float32Array(x.length);
  for (let n = 0; n < x.length; n++) {
    let s = 0;
    for (const c of combs) { const y = c.b[c.i]; c.b[c.i] = x[n] + y * 0.78; c.i = (c.i + 1) % c.d; s += y; }
    s *= 0.25;
    for (const a of aps) { const y = a.b[a.i]; const v = s + y * 0.5; a.b[a.i] = v; a.i = (a.i + 1) % a.d; s = y - v * 0.5; }
    out[n] = x[n] * (1 - mix) + s * mix * 1.6;
  }
  return out;
}
function tone(sec, fFn, envFn, harm = [1]) {
  const b = buf(sec); let ph = 0;
  for (let i = 0; i < b.length; i++) {
    const t = i / SR; ph += 2 * Math.PI * fFn(t) / SR;
    let v = 0; harm.forEach((a, k) => (v += a * Math.sin(ph * (k + 1))));
    b[i] = v * envFn(t);
  }
  return b;
}
const expEnv = (dec, att = 0.003) => (t) => (t < att ? t / att : Math.exp(-(t - att) / dec));
function mixInto(dst, src, at, gain = 1) { const o = Math.round(at * SR); for (let i = 0; i < src.length; i++) { const j = o + i; if (j >= 0 && j < dst.length) dst[j] += src[i] * gain; } }
function norm(b, peak = 0.9) { let m = 0; for (const v of b) m = Math.max(m, Math.abs(v)); if (m > 0) for (let i = 0; i < b.length; i++) b[i] *= peak / m; return b; }

/* ---------- sound effektlar ---------- */
const SFX = {};
{ // whoosh — sahna o'tishi
  const d = 0.75, n = buf(d); for (let i = 0; i < n.length; i++) n[i] = noise();
  const f = svf(n, (t) => 300 + 3200 * Math.sin(Math.PI * Math.min(1, t / d)) ** 1.5, 0.5);
  for (let i = 0; i < f.length; i++) { const t = i / SR; f[i] *= Math.sin(Math.PI * t / d) ** 2; }
  SFX.whoosh = norm(reverb(f, 0.25), 0.8);
}
{ // swish — kichik o'tish
  const d = 0.38, n = buf(d); for (let i = 0; i < n.length; i++) n[i] = noise();
  const f = svf(n, (t) => 1500 + 5000 * (t / d), 0.6);
  for (let i = 0; i < f.length; i++) { const t = i / SR; f[i] *= Math.sin(Math.PI * t / d) ** 2; }
  SFX.swish = norm(f, 0.6);
}
{ // click — sichqoncha
  const d = 0.06, n = buf(d); for (let i = 0; i < n.length; i++) n[i] = noise() * Math.exp(-(i / SR) / 0.004);
  const hp = svf(n, () => 3000, 0.8, 'hp'); const s = tone(d, () => 2100, expEnv(0.008));
  for (let i = 0; i < hp.length; i++) hp[i] = hp[i] * 0.7 + s[i] * 0.5;
  SFX.click = norm(hp, 0.85);
}
SFX.pop = norm(reverb(tone(0.18, (t) => 950 - 2400 * t, expEnv(0.045), [1, 0.25]), 0.15), 0.75);
{ // chime — muvaffaqiyat
  const b = buf(1.6);
  [[1318.5, 0], [1975.5, 0.08], [2637, 0.16]].forEach(([f, o]) => mixInto(b, tone(1.4, () => f, expEnv(0.45), [1, 0.3, 0.12]), o, 0.4));
  SFX.chime = norm(reverb(b, 0.35, 1.1), 0.7);
}
{ // notify — telefon bildirishnomasi
  const b = buf(0.9);
  mixInto(b, tone(0.4, () => 987.8, expEnv(0.12), [1, 0.4]), 0, 0.6);
  mixInto(b, tone(0.6, () => 1480, expEnv(0.2), [1, 0.4]), 0.13, 0.6);
  SFX.notify = norm(reverb(b, 0.25), 0.75);
}
SFX.beep = norm(tone(0.2, () => 1760, (t) => (t < 0.005 ? t / 0.005 : t > 0.15 ? Math.max(0, 1 - (t - 0.15) / 0.05) : 1), [1, 0, 0.2]), 0.6);
{ // shutter — kamera
  const b = buf(0.3);
  [0, 0.085].forEach((o, k) => { const n = buf(0.06); for (let i = 0; i < n.length; i++) n[i] = noise() * Math.exp(-(i / SR) / (k ? 0.015 : 0.008)); mixInto(b, svf(n, () => 2500, 0.7), o, k ? 0.8 : 1); });
  SFX.shutter = norm(b, 0.8);
}
{ // lock — qulf yopilishi
  const b = buf(0.8);
  mixInto(b, tone(0.6, (t) => 140 - 80 * Math.min(1, t * 6), expEnv(0.12), [1, 0.5]), 0, 0.9);
  const n = buf(0.05); for (let i = 0; i < n.length; i++) n[i] = noise() * Math.exp(-(i / SR) / 0.006);
  mixInto(b, svf(n, () => 3500, 0.5), 0, 0.6);
  mixInto(b, tone(0.4, () => 2349, expEnv(0.1), [1, 0.3]), 0.06, 0.25);
  SFX.lock = norm(reverb(b, 0.2), 0.9);
}
{ // unlock — ochilish
  const b = buf(1.0);
  mixInto(b, tone(0.5, () => 659.3, expEnv(0.15), [1, 0.3]), 0, 0.5);
  mixInto(b, tone(0.7, () => 987.8, expEnv(0.25), [1, 0.3]), 0.1, 0.5);
  SFX.unlock = norm(reverb(b, 0.3), 0.7);
}
SFX.micOn = norm(tone(0.22, (t) => 520 + 2600 * t, (t) => Math.sin(Math.PI * Math.min(1, t / 0.22)), [1, 0.2]), 0.6);
{ // sparkle — AI
  const b = buf(1.4); const notes = [88, 91, 95, 98, 100, 103];
  notes.forEach((m, k) => mixInto(b, tone(0.6, () => midi(m), expEnv(0.18), [1, 0.15]), k * 0.07, 0.35));
  SFX.sparkle = norm(reverb(b, 0.45, 1.2), 0.6);
}
{ // riser — intro
  const d = 1.7, n = buf(d); for (let i = 0; i < n.length; i++) n[i] = noise();
  const f = svf(n, (t) => 200 + 6000 * (t / d) ** 2, 0.4);
  const s = tone(d, (t) => 180 + 500 * (t / d) ** 2, () => 1, [1, 0.3, 0.1]);
  for (let i = 0; i < f.length; i++) { const t = i / SR; const e = (t / d) ** 2.2; f[i] = (f[i] * 0.7 + s[i] * 0.25) * e; }
  SFX.riser = norm(reverb(f, 0.3), 0.75);
}
{ // impact — logotip
  const b = buf(2.2);
  mixInto(b, tone(2.0, (t) => 58 - 18 * Math.min(1, t), expEnv(0.55), [1, 0.35, 0.1]), 0, 1);
  const n = buf(0.5); for (let i = 0; i < n.length; i++) n[i] = noise() * Math.exp(-(i / SR) / 0.07);
  mixInto(b, svf(n, () => 900, 0.6, 'lp'), 0, 0.8);
  mixInto(b, tone(1.8, () => 523.25, expEnv(0.6), [1, 0.5, 0.25]), 0.02, 0.18);
  mixInto(b, tone(1.8, () => 783.99, expEnv(0.6), [1, 0.4]), 0.02, 0.12);
  SFX.impact = norm(reverb(b, 0.35, 1.3), 0.95);
}

/* ---------- fon musiqasi (98 bpm, Am–F–C–G) ---------- */
function music() {
  const bpm = 98, beat = 60 / bpm, bar = beat * 4;
  const pad = new Float32Array(N), arp = new Float32Array(N), drum = new Float32Array(N);
  const prog = [[57, 60, 64, 69], [53, 57, 60, 65], [48, 55, 60, 64], [55, 59, 62, 67]]; // Am F C G
  const bass = [45, 41, 48, 43];
  const startBeat = 2.2; // intro riser'dan keyin to'liq
  for (let b = 0; b * bar < TOTAL; b++) {
    const ch = prog[b % 4], t0 = b * bar;
    // pad
    for (const m of ch) for (const det of [-0.08, 0.08]) {
      const f = midi(m) * Math.pow(2, det / 12);
      mixInto(pad, tone(bar + 0.6, () => f, (t) => Math.min(1, t / 0.6) * Math.min(1, Math.max(0, (bar + 0.6 - t) / 0.6)), [1, 0.18, 0.05]), t0, 0.05);
    }
    // bass
    mixInto(pad, tone(bar, () => midi(bass[b % 4]), (t) => Math.min(1, t / 0.02) * Math.exp(-t / 1.4), [1, 0.45, 0.12]), t0, 0.22);
    if (t0 < startBeat) continue;
    // arpedjio (8-lik notalar)
    const seq = [ch[0] + 12, ch[1] + 12, ch[2] + 12, ch[3] + 12, ch[2] + 12, ch[1] + 12, ch[2] + 12, ch[3] + 12];
    seq.forEach((m, k) => mixInto(arp, tone(0.5, () => midi(m), expEnv(0.16), [1, 0.35, 0.1]), t0 + k * beat / 2, 0.13));
    // yengil ritm
    for (let k = 0; k < 4; k++) {
      const tb = t0 + k * beat;
      mixInto(drum, tone(0.35, (t) => 110 * Math.exp(-t * 18) + 45, expEnv(0.11)), tb, 0.55);
      const h = buf(0.05); for (let i = 0; i < h.length; i++) h[i] = noise() * Math.exp(-(i / SR) / 0.012);
      mixInto(drum, svf(h, () => 8000, 0.7, 'hp'), tb + beat / 2, 0.1);
      if (k === 1 || k === 3) { const s = buf(0.18); for (let i = 0; i < s.length; i++) s[i] = noise() * Math.exp(-(i / SR) / 0.05); mixInto(drum, svf(s, () => 1800, 0.8), tb, 0.12); }
    }
  }
  const m = new Float32Array(N);
  const pr = reverb(pad, 0.35, 1.25), ar = reverb(arp, 0.4, 1.1);
  for (let i = 0; i < N; i++) {
    const t = i / SR;
    const fade = Math.min(1, t / 1.5) * Math.min(1, Math.max(0, (TOTAL - t) / 3.0));
    m[i] = (pr[i] + ar[i] + drum[i] * 0.7) * fade;
  }
  return norm(m, 0.8);
}

/* ---------- WAV o'qish/yozish ---------- */
function readWav(file) {
  const b = fs.readFileSync(file); let p = 12, rate = 44100, ch = 1;
  while (p < b.length - 8) {
    const id = b.toString('ascii', p, p + 4), size = b.readUInt32LE(p + 4);
    if (id === 'fmt ') { ch = b.readUInt16LE(p + 10); rate = b.readUInt32LE(p + 12); }
    if (id === 'data') { const n = size / 2 / ch; const out = new Float32Array(n); for (let i = 0; i < n; i++) out[i] = b.readInt16LE(p + 8 + i * 2 * ch) / 32768; if (rate !== SR) throw new Error('SR ' + rate); return out; }
    p += 8 + size + (size % 2);
  }
  throw new Error('data yo\'q: ' + file);
}
function writeWav(file, L, R) {
  const n = L.length, b = Buffer.alloc(44 + n * 4);
  b.write('RIFF', 0); b.writeUInt32LE(36 + n * 4, 4); b.write('WAVE', 8); b.write('fmt ', 12); b.writeUInt32LE(16, 16);
  b.writeUInt16LE(1, 20); b.writeUInt16LE(2, 22); b.writeUInt32LE(SR, 24); b.writeUInt32LE(SR * 4, 28); b.writeUInt16LE(4, 32); b.writeUInt16LE(16, 34);
  b.write('data', 36); b.writeUInt32LE(n * 4, 40);
  for (let i = 0; i < n; i++) { b.writeInt16LE(Math.round(Math.max(-1, Math.min(1, L[i])) * 32767), 44 + i * 4); b.writeInt16LE(Math.round(Math.max(-1, Math.min(1, R[i])) * 32767), 46 + i * 4); }
  fs.writeFileSync(file, b);
}

/* ---------- miks ---------- */
console.log('Musiqa sintezi…');
const mus = music();
const voice = new Float32Array(N), sfx = new Float32Array(N);
for (const v of TL.voice) mixInto(voice, readWav(v.file), v.t, v.voice === 'N' ? 1.0 : 1.05);
for (const s of TL.sfx) { if (!SFX[s.name]) throw new Error('SFX yo\'q: ' + s.name); mixInto(sfx, SFX[s.name], s.t, s.vol); }

// ovoz chiqqanda musiqani pasaytirish (ducking)
const duck = new Float32Array(N); let env = 0;
for (let i = 0; i < N; i++) {
  const a = Math.abs(voice[i]); const k = a > env ? 1 - Math.exp(-1 / (0.02 * SR)) : 1 - Math.exp(-1 / (0.45 * SR));
  env += (a - env) * k;
}
env = 0;
for (let i = 0; i < N; i++) { const a = Math.min(1, Math.abs(voice[i]) * 6); const k = a > env ? 1 - Math.exp(-1 / (0.03 * SR)) : 1 - Math.exp(-1 / (0.6 * SR)); env += (a - env) * k; duck[i] = 1 - 0.62 * Math.min(1, env); }

const L = new Float32Array(N), R = new Float32Array(N);
const d = Math.round(0.012 * SR); // musiqaga yengil stereo kenglik
for (let i = 0; i < N; i++) {
  const mv = 0.30 * duck[i];
  const c = voice[i] * 0.95 + sfx[i] * 0.55;
  L[i] = c + mus[i] * mv;
  R[i] = c + (i >= d ? mus[i - d] : 0) * mv;
}
let peak = 0; for (let i = 0; i < N; i++) peak = Math.max(peak, Math.abs(L[i]), Math.abs(R[i]));
const g = 0.89 / peak; for (let i = 0; i < N; i++) { L[i] *= g; R[i] *= g; }
writeWav('build/mix.wav', L, R);
console.log('Tayyor: build/mix.wav', TOTAL.toFixed(1) + 's', 'sfx:', TL.sfx.length, 'ovoz:', TL.voice.length);
