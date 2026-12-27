import { chromium } from 'playwright';
const [,, path, out] = process.argv;
const b = await chromium.launch({ args: ['--disable-gpu'] });
const c = await b.newContext({ viewport: { width: 1280, height: 720 }, locale: 'ar', storageState: 'out/state-admin.json' });
const p = await c.newPage();
await p.goto('http://127.0.0.1:8123/dashboard/' + path);
await p.waitForTimeout(2000);
await p.screenshot({ path: out });
await b.close();
