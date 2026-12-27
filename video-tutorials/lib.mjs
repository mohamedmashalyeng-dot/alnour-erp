// Shared helpers for recording Arabic explainer videos of the ERP.
import { chromium } from 'playwright';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

export const BASE = process.env.VIDEO_BASE || 'http://127.0.0.1:8123';
export const FFMPEG = process.env.FFMPEG ||
  'C:/Users/Dell/AppData/Local/Programs/Python/Python312/Lib/site-packages/imageio_ffmpeg/binaries/ffmpeg-win-x86_64-v9.0.2.exe';
export const VOICE = process.env.VIDEO_VOICE || 'ar-EG-SalmaNeural';
export const OUT = path.resolve('out');

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
export { sleep };

/** Generate narration mp3 for one text; returns {file, ms}. Cached by text hash. */
export function tts(text, name) {
  const dir = path.join(OUT, 'audio');
  fs.mkdirSync(dir, { recursive: true });
  const file = path.join(dir, name + '.mp3');
  const txt = file + '.txt';
  if (!(fs.existsSync(file) && fs.existsSync(txt) && fs.readFileSync(txt, 'utf8') === text)) {
    const r = spawnSync('python', ['-m', 'edge_tts', '--voice', VOICE, '--rate=-5%', '--text', text, '--write-media', file],
      { encoding: 'utf8' });
    if (r.status !== 0 || !fs.existsSync(file)) throw new Error('TTS failed: ' + (r.stderr || r.stdout));
    fs.writeFileSync(txt, text);
  }
  return { file, ms: durationMs(file) };
}

export function durationMs(file) {
  const r = spawnSync(FFMPEG, ['-i', file], { encoding: 'utf8' });
  const m = /Duration: (\d+):(\d+):(\d+\.\d+)/.exec(r.stderr);
  if (!m) throw new Error('no duration for ' + file);
  return Math.round((+m[1] * 3600 + +m[2] * 60 + +m[3]) * 1000);
}

/** Overlay (caption bar, highlight ring, fake cursor, title card) injected into every page. */
const OVERLAY_JS = `
(() => {
  if (window.__ov) return; window.__ov = true;
  const st = document.createElement('style');
  st.textContent = \`
   #v-cap{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);max-width:82%;z-index:2147483647;
     background:rgba(15,23,42,.92);color:#fff;font:600 22px/1.7 Cairo,sans-serif;direction:rtl;text-align:center;
     padding:10px 26px;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.35);transition:opacity .3s;opacity:0;pointer-events:none}
   #v-cap.on{opacity:1}
   #v-ring{position:fixed;z-index:2147483646;border:4px solid #f97316;border-radius:14px;pointer-events:none;
     box-shadow:0 0 0 9999px rgba(15,23,42,.38),0 0 22px 4px rgba(249,115,22,.7);transition:all .45s ease;opacity:0}
   #v-ring.on{opacity:1}
   #v-cur{position:fixed;z-index:2147483647;width:26px;height:26px;border-radius:50%;background:rgba(249,115,22,.85);
     border:3px solid #fff;box-shadow:0 2px 10px rgba(0,0,0,.4);pointer-events:none;transition:left .7s ease,top .7s ease,transform .15s;left:-50px;top:-50px}
   #v-cur.click{transform:scale(.6)}
   #v-title{position:fixed;inset:0;z-index:2147483647;background:linear-gradient(135deg,#0f172a,#7c2d12);color:#fff;display:flex;
     flex-direction:column;align-items:center;justify-content:center;gap:14px;direction:rtl;font-family:Cairo,sans-serif;transition:opacity .6s}
   #v-title small{font-size:22px;color:#fdba74;font-weight:600}
   #v-title b{font-size:56px;font-weight:800}
   #v-title.off{opacity:0;pointer-events:none}
  \`;
  document.documentElement.appendChild(st);
  const mk = (id) => { const d = document.createElement('div'); d.id = id; document.documentElement.appendChild(d); return d; };
  mk('v-cap'); mk('v-ring'); mk('v-cur');
})();`;

export class Rec {
  constructor(page) { this.page = page; }

  async inject() { await this.page.evaluate(OVERLAY_JS); }

  async titleCard(kicker, title) {
    await this.page.evaluate(([k, t]) => {
      let d = document.getElementById('v-title');
      if (!d) { d = document.createElement('div'); d.id = 'v-title'; document.documentElement.appendChild(d); }
      d.className = ''; d.innerHTML = `<small>${k}</small><b>${t}</b>`;
    }, [kicker, title]);
  }
  async hideTitle() { await this.page.evaluate(() => document.getElementById('v-title')?.classList.add('off')); }

  async caption(text) {
    await this.page.evaluate((t) => { const c = document.getElementById('v-cap'); if (!c) return; c.textContent = t; c.classList.add('on'); }, text);
  }
  async captionOff() { await this.page.evaluate(() => document.getElementById('v-cap')?.classList.remove('on')); }

  /** Scroll target into view (smoothly) and ring it. `target` = selector string or Locator. */
  async focus(target, pad = 8) {
    const loc = typeof target === 'string' ? this.page.locator(target).first() : target.filter({ visible: true }).first();
    await loc.scrollIntoViewIfNeeded({ timeout: 2500 }).catch(() => {});
    await sleep(350);
    const box = await loc.boundingBox({ timeout: 2500 }).catch(() => null);
    if (!box) { console.log('\n   ! target not found'); return; }
    await this.page.evaluate(([b, pad]) => {
      const r = document.getElementById('v-ring');
      Object.assign(r.style, { left: b.x - pad + 'px', top: b.y - pad + 'px', width: b.width + pad * 2 + 'px', height: b.height + pad * 2 + 'px' });
      r.classList.add('on');
    }, [box, pad]);
  }
  /** Ring the union of several elements (e.g. a whole row of filters). */
  async focusAll(targets, pad = 8) {
    const boxes = [];
    for (const t of targets) {
      const loc = typeof t === 'string' ? this.page.locator(t).first() : t.filter({ visible: true }).first();
      await loc.scrollIntoViewIfNeeded({ timeout: 2500 }).catch(() => {});
      const b = await loc.boundingBox({ timeout: 2500 }); if (b) boxes.push(b);
    }
    if (!boxes.length) return;
    const x = Math.min(...boxes.map((b) => b.x)), y = Math.min(...boxes.map((b) => b.y));
    const x2 = Math.max(...boxes.map((b) => b.x + b.width)), y2 = Math.max(...boxes.map((b) => b.y + b.height));
    await this.page.evaluate(([b, pad]) => {
      const r = document.getElementById('v-ring');
      Object.assign(r.style, { left: b.x - pad + 'px', top: b.y - pad + 'px', width: b.w + pad * 2 + 'px', height: b.h + pad * 2 + 'px' });
      r.classList.add('on');
    }, [{ x, y, w: x2 - x, h: y2 - y }, pad]);
  }
  async unfocus() { await this.page.evaluate(() => document.getElementById('v-ring')?.classList.remove('on')); }

  /** Move the visible cursor to an element, then click it. */
  async click(target) {
    const loc = typeof target === 'string' ? this.page.locator(target).first() : target.filter({ visible: true }).first();
    await loc.scrollIntoViewIfNeeded({ timeout: 2500 }).catch(() => {});
    const box = await loc.boundingBox({ timeout: 2500 }).catch(() => null);
    if (!box) { console.log('\n   ! click target not found'); return; }
    const x = box.x + box.width / 2, y = box.y + box.height / 2;
    await this.page.evaluate(([x, y]) => { const c = document.getElementById('v-cur'); c.style.left = x - 13 + 'px'; c.style.top = y - 13 + 'px'; }, [x, y]);
    await sleep(850);
    await this.page.evaluate(() => document.getElementById('v-cur').classList.add('click'));
    await loc.click();
    await sleep(200);
    await this.page.evaluate(() => document.getElementById('v-cur').classList.remove('click'));
  }

  async type(target, text, delay = 90) {
    const loc = typeof target === 'string' ? this.page.locator(target).first() : target.filter({ visible: true }).first();
    await this.click(loc);
    await loc.pressSequentially(text, { delay });
  }

  async scrollBy(dy, ms = 1200) {
    await this.page.evaluate(async ([dy, ms]) => {
      const el = document.querySelector('main') && document.querySelector('main').scrollHeight > document.querySelector('main').clientHeight + 5
        ? document.querySelector('main') : document.scrollingElement;
      const start = el.scrollTop, t0 = performance.now();
      await new Promise((res) => { const f = (t) => { const k = Math.min(1, (t - t0) / ms); el.scrollTop = start + dy * (k < .5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2); k < 1 ? requestAnimationFrame(f) : res(); }; requestAnimationFrame(f); });
    }, [dy, ms]);
  }
  async scrollTop() { await this.page.evaluate(() => { (document.querySelector('main') || document.scrollingElement).scrollTop = 0; document.scrollingElement.scrollTop = 0; }); }
}

export async function login(browser, who = 'admin') {
  const file = path.join(OUT, `state-${who}.json`);
  if (fs.existsSync(file)) return file;
  const pw = process.env.VIDEO_DEMO_PASSWORD; // password of the LOCAL demo users (set by the seeders); never commit one
  if (!pw) throw new Error('Set VIDEO_DEMO_PASSWORD to the demo users password');
  const creds = who === 'admin' ? ['admin@example.test', pw] : ['cashier@example.test', pw];
  const c = await browser.newContext({ viewport: { width: 1280, height: 720 }, locale: 'ar' });
  const p = await c.newPage();
  await p.goto(BASE + '/dashboard/login');
  await p.fill('input[type=email]', creds[0]);
  await p.fill('input[type=password]', creds[1]);
  await p.keyboard.press('Enter');
  await p.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 60000, waitUntil: 'commit' });
  await c.storageState({ path: file });
  await c.close();
  return file;
}

/**
 * Record one scenario to out/<id>.mp4.
 * scenario = { id, title, kicker?, path?, who?, setup?(page), segments:[{ say, do?(rec,page) }] }
 */
export async function recordScenario(browser, sc) {
  const state = await login(browser, sc.who || 'admin');
  const segs = sc.segments.map((s, i) => ({ ...s, audio: tts(s.say, `${sc.id}-${i}`) }));
  const introAudio = tts(sc.intro || `أهلاً بيك. في الفيديو ده هنشرح صفحة ${sc.title}.`, `${sc.id}-intro`);

  const vdir = path.join(OUT, 'raw', sc.id);
  fs.rmSync(vdir, { recursive: true, force: true });
  fs.mkdirSync(vdir, { recursive: true });
  const ctx = await browser.newContext({
    viewport: { width: 1280, height: 720 }, locale: 'ar', storageState: state,
    recordVideo: { dir: vdir, size: { width: 1280, height: 720 } },
  });
  const page = await ctx.newPage();
  const t0 = Date.now();
  const at = () => Date.now() - t0;
  const rec = new Rec(page);
  const timeline = [];

  await page.goto(BASE + '/dashboard/' + (sc.path ?? ''));
  await page.waitForLoadState('networkidle').catch(() => {});
  if (sc.setup) await sc.setup(page, rec);
  await sleep(1200);
  for (let i = 0; ; i++) {
    try { await rec.inject(); break; } catch (e) { if (i > 4) throw e; await sleep(1000); }
  }
  const lead = at(); // video before this instant is just page loading: trimmed below

  // intro title card with intro narration
  await rec.titleCard(sc.kicker || 'شرح النظام', sc.title);
  timeline.push({ file: introAudio.file, at: at() + 300 });
  await sleep(introAudio.ms + 900);
  await rec.hideTitle();
  await sleep(700);

  for (const s of segs) {
    await rec.caption(s.say);
    timeline.push({ file: s.audio.file, at: at() });
    const started = Date.now();
    if (s.do) await s.do(rec, page);
    const remaining = s.audio.ms + 600 - (Date.now() - started);
    if (remaining > 0) await sleep(remaining);
    await rec.unfocus();
  }
  await rec.captionOff();
  await sleep(900);

  const video = page.video();
  await ctx.close();
  const webm = await video.path();

  // mux: delay each narration clip to its timeline offset
  const out = path.join(OUT, sc.id + '.mp4');
  const args = ['-y', '-ss', (lead / 1000).toFixed(2), '-i', webm];
  timeline.forEach((t) => { t.at = Math.max(0, t.at - lead); args.push('-i', t.file); });
  const filt = timeline.map((t, i) => `[${i + 1}:a]adelay=${t.at}|${t.at}[a${i}]`).join(';') +
    ';' + timeline.map((_, i) => `[a${i}]`).join('') + `amix=inputs=${timeline.length}:normalize=0:dropout_transition=0[aout]`;
  args.push('-filter_complex', filt, '-map', '0:v', '-map', '[aout]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23',
    '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-shortest', out);
  const r = spawnSync(FFMPEG, args, { encoding: 'utf8' });
  if (r.status !== 0) throw new Error('ffmpeg failed: ' + r.stderr.slice(-800));
  return out;
}

export async function main(scenarios, ids) {
  const browser = await chromium.launch({ args: ['--disable-gpu'] });
  const list = ids.length ? scenarios.filter((s) => ids.includes(s.id)) : scenarios;
  for (const sc of list) {
    process.stdout.write(`▶ ${sc.id} ... `);
    const t = Date.now();
    try { const f = await recordScenario(browser, sc); console.log(`ok (${Math.round((Date.now() - t) / 1000)}s) → ${f}`); }
    catch (e) { console.log('FAILED: ' + e.message); }
  }
  await browser.close();
}
