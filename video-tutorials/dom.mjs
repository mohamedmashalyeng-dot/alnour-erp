import { chromium } from 'playwright';
const b = await chromium.launch({ args: ['--disable-gpu'] });
const c = await b.newContext({ viewport: { width: 1280, height: 720 }, locale: 'ar', storageState: 'out/state-admin.json' });
const p = await c.newPage();
await p.goto('http://127.0.0.1:8123/dashboard/products');
await p.waitForLoadState('networkidle');
const r = await p.evaluate(() => {
  const i = document.querySelector('input[placeholder^="ابحث بالاسم"]');
  let e = i, chain = [];
  for (let k = 0; k < 5 && e; k++, e = e.parentElement) chain.push(e.tagName + '.' + (e.className || '').toString().slice(0, 80) + ' kids=' + e.children.length + ' h=' + Math.round(e.getBoundingClientRect().height) + ' w=' + Math.round(e.getBoundingClientRect().width));
  return chain;
});
console.log(r.join('\n'));
await b.close();
