// 1-qadam: diktor/AI/o'quvchi ovozlarini yaratadi va sahnalar vaqt jadvalini (timeline) hisoblaydi.
import { MsEdgeTTS, OUTPUT_FORMAT } from 'msedge-tts';
import ffmpegPath from 'ffmpeg-static';
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import './timeexpr.js';
import { DEFAULTS, SCENES, VOICES } from './narration.mjs';

const OUT = 'build/voice';
fs.mkdirSync(OUT, { recursive: true });

async function tts(text, v, file) {
  for (let attempt = 1; attempt <= 6; attempt++) {
    try {
      const t = new MsEdgeTTS();
      await t.setMetadata(v.voice, OUTPUT_FORMAT.AUDIO_24KHZ_96KBITRATE_MONO_MP3);
      const { audioStream } = t.toStream(text, { rate: v.rate, pitch: v.pitch });
      const chunks = [];
      for await (const c of audioStream) chunks.push(c);
      t.close();
      const buf = Buffer.concat(chunks);
      if (buf.length < 2000) throw new Error('bo\'sh audio');
      fs.writeFileSync(file, buf);
      return;
    } catch (e) {
      console.warn(`  TTS urinish ${attempt} xato: ${e.message}`);
      if (attempt === 6) throw e;
    }
  }
}

export function wavDuration(file) {
  const b = fs.readFileSync(file);
  let p = 12;
  let rate = 44100, ch = 1, bits = 16;
  while (p < b.length - 8) {
    const id = b.toString('ascii', p, p + 4);
    const size = b.readUInt32LE(p + 4);
    if (id === 'fmt ') { ch = b.readUInt16LE(p + 10); rate = b.readUInt32LE(p + 12); bits = b.readUInt16LE(p + 22); }
    if (id === 'data') return size / (rate * ch * (bits / 8));
    p += 8 + size + (size % 2);
  }
  throw new Error('WAV data topilmadi: ' + file);
}

const timeline = { fps: 30, scenes: [], voice: [], sfx: [] };
let cursor = 0;

for (const s of SCENES) {
  const lead = s.lead ?? DEFAULTS.lead;
  const tail = s.tail ?? DEFAULTS.tail;
  let local = lead;
  const cues = {};
  for (const [i, line] of s.lines.entries()) {
    const v = VOICES[line.voice];
    const hash = crypto.createHash('sha1').update(JSON.stringify([line.text, v])).digest('hex').slice(0, 10);
    const base = path.join(OUT, `${s.id}-${line.key}-${hash}`);
    if (!fs.existsSync(base + '.wav')) {
      console.log(`TTS: ${s.id}/${line.key} (${line.voice})`);
      await tts(line.text, v, base + '.mp3');
      execFileSync(ffmpegPath, ['-y', '-loglevel', 'error', '-i', base + '.mp3', '-ar', '44100', '-ac', '1', '-c:a', 'pcm_s16le', base + '.wav']);
    }
    const dur = wavDuration(base + '.wav');
    if (i > 0) local += line.gap ?? s.lines[i - 1].gapAfter ?? (s.gap ?? DEFAULTS.gap);
    cues[line.key] = { start: +local.toFixed(3), dur: +dur.toFixed(3), voice: line.voice, text: line.text };
    timeline.voice.push({ t: +(cursor + local).toFixed(3), file: base + '.wav', voice: line.voice });
    local += dur;
  }
  const dur = Math.max(local + tail, s.minDur ?? 0);
  const scene = { id: s.id, title: s.title, start: +cursor.toFixed(3), dur: +dur.toFixed(3), cues, events: {} };
  // hodisalar ketma-ket (bir-biriga tayanishi mumkin)
  for (const [k, expr] of Object.entries(s.events ?? {})) scene.events[k] = +globalThis.resolveAt(expr, scene).toFixed(3);
  if (s.id !== 'intro') timeline.sfx.push({ t: +Math.max(0, cursor - 0.25).toFixed(3), name: 'whoosh', vol: 0.45 });
  for (const [expr, name, vol] of s.sfx ?? []) {
    timeline.sfx.push({ t: +(cursor + globalThis.resolveAt(expr, scene)).toFixed(3), name, vol: vol ?? 0.5 });
  }
  timeline.scenes.push(scene);
  cursor += dur;
}
timeline.total = +cursor.toFixed(3);

fs.writeFileSync('build/timeline.json', JSON.stringify(timeline, null, 2));
fs.writeFileSync('build/timeline.js', 'window.TIMELINE = ' + JSON.stringify(timeline) + ';\n');
console.log('Jami davomiylik:', timeline.total.toFixed(1), 's');
for (const s of timeline.scenes) console.log(`  ${s.id.padEnd(9)} ${s.start.toFixed(1).padStart(6)}s  +${s.dur.toFixed(1)}s`);
