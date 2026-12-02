// 3-qadam: sahnalarni o'rnatilgan Edge'da kadrma-kadr chizib, build/video.mp4 (ovozsiz) yaratadi.
//   node render.mjs                 — to'liq video
//   node render.mjs --stills 5,20   — faqat shu soniyalardagi kadrlar (build/stills/*.png)
import { chromium } from 'playwright-core';
import ffmpegPath from 'ffmpeg-static';
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const TL = JSON.parse(fs.readFileSync('build/timeline.json', 'utf8'));
const FPS = TL.fps;
const args = process.argv.slice(2);
const stillsArg = args.includes('--stills') ? args[args.indexOf('--stills') + 1] : null;
const workers = Number(args.includes('--workers') ? args[args.indexOf('--workers') + 1] : 4);

async function openPage(browser) {
  const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
  page.on('pageerror', (e) => console.error('SAHIFA XATOSI:', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.error('console:', m.text()); });
  await page.goto(pathToFileURL(path.resolve('index.html')).href + '?render=1', { waitUntil: 'networkidle' });
  await page.evaluate(() => window.__ready);
  const fontOk = await page.evaluate(() => document.fonts.check('700 20px "Plus Jakarta Sans"'));
  if (!fontOk) console.warn('OGOHLANTIRISH: Plus Jakarta Sans yuklanmadi (internet?) — zaxira shrift ishlatiladi');
  return page;
}

const browser = await chromium.launch({ channel: 'msedge', headless: true });
try {
  if (stillsArg) {
    fs.mkdirSync('build/stills', { recursive: true });
    const page = await openPage(browser);
    for (const t of stillsArg.split(',').map(Number)) {
      await page.evaluate((x) => window.renderFrame(x), t);
      const f = `build/stills/t${String(t.toFixed(1)).padStart(6, '0')}.png`;
      await page.screenshot({ path: f });
      console.log(f);
    }
  } else {
    const frames = Math.ceil(TL.total * FPS);
    fs.mkdirSync('build/parts', { recursive: true });
    const per = Math.ceil(frames / workers);
    const started = Date.now();
    let done = 0;
    const renderPart = async (w) => {
      const from = w * per, to = Math.min(frames, from + per);
      const page = await openPage(browser);
      const out = `build/parts/part${w}.mp4`;
      const ff = spawn(ffmpegPath, ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'mjpeg', '-i', '-',
        '-c:v', 'libx264', '-preset', 'medium', '-crf', '17', '-pix_fmt', 'yuv420p', '-r', String(FPS), out], { stdio: ['pipe', 'inherit', 'inherit'] });
      const closed = new Promise((res, rej) => ff.on('close', (c) => (c === 0 ? res() : rej(new Error('ffmpeg ' + c)))));
      for (let f = from; f < to; f++) {
        await page.evaluate((x) => window.renderFrame(x), f / FPS);
        const buf = await page.screenshot({ type: 'jpeg', quality: 93 });
        if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
        done++;
        if (done % 150 === 0) { const s = (Date.now() - started) / 1000; console.log(`${done}/${frames} kadr · ${(done / s).toFixed(1)} kadr/s`); }
      }
      ff.stdin.end();
      await closed;
      await page.close();
      return out;
    };
    const parts = await Promise.all(Array.from({ length: workers }, (_, w) => renderPart(w)));
    fs.writeFileSync('build/parts/list.txt', parts.map((p) => `file '${path.basename(p)}'`).join('\n'));
    await new Promise((res, rej) => spawn(ffmpegPath, ['-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', 'build/parts/list.txt', '-c', 'copy', 'build/video.mp4'], { stdio: 'inherit' }).on('close', (c) => (c === 0 ? res() : rej(new Error('concat ' + c)))));
    console.log('Tayyor: build/video.mp4', ((Date.now() - started) / 1000).toFixed(0) + 's');
  }
} finally {
  await browser.close();
}
