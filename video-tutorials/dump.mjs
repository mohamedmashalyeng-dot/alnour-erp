import { chromium } from 'playwright';
import { login } from './lib.mjs';
const paths = process.argv.slice(2);
const b = await chromium.launch({ args: ['--disable-gpu'] });
const st = await login(b);
const c = await b.newContext({ viewport: { width: 1280, height: 720 }, locale: 'ar', storageState: st });
const p = await c.newPage();
for (const path of paths) {
  await p.goto('' + (process.env.VIDEO_BASE || 'http://127.0.0.1:8123') + '/dashboard/' + path);
  await p.waitForLoadState('networkidle').catch(() => {});
  await p.waitForTimeout(800);
  const d = await p.evaluate(() => {
    const vis = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && !e.closest('aside'); };
    const t = (e) => (e.innerText || e.value || '').replace(/\s+/g, ' ').trim().slice(0, 40);
    const q = (s) => [...document.querySelectorAll(s)].filter(vis).map(t).filter(Boolean);
    return {
      h: q('h1,h2,h3').slice(0, 10), btn: q('main button, main a.btn, main [role=button], header button').slice(0, 25),
      links: q('main a').filter((x) => x.length < 28).slice(0, 15),
      ph: [...document.querySelectorAll('main input,main textarea')].filter(vis).map((e) => e.placeholder || e.name || e.type).slice(0, 12),
      th: q('th').slice(0, 14), sel: document.querySelectorAll('main select').length,
      title: document.title, url: location.pathname,
    };
  });
  console.log('=== ' + path + '\n' + JSON.stringify(d));
}
await b.close();
