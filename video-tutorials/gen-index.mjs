// Builds out/site/ (index.html + mp4s) to be uploaded as public/tutorials/ on the server.
import fs from 'node:fs';
import { scenarios as a } from './scenarios.mjs';
import { scenarios as b } from './scenarios-sales-inventory.mjs';
import { scenarios as c } from './scenarios-accounting-hr.mjs';
const all = [...a, ...b, ...c];
fs.rmSync('out/site', { recursive: true, force: true });
fs.mkdirSync('out/site', { recursive: true });
const groups = new Map();
for (const s of all) {
  if (!fs.existsSync(`out/${s.id}.mp4`)) continue;
  fs.copyFileSync(`out/${s.id}.mp4`, `out/site/${s.id}.mp4`);
  const k = s.kicker || 'لوحة التحكم والمنتجات';
  if (!groups.has(k)) groups.set(k, []);
  groups.get(k).push(s);
}
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;');
const html = `<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>فيديوهات شرح النظام</title>
<style>body{font-family:Cairo,Tahoma,sans-serif;background:#f1f5f9;margin:0;color:#0f172a}header{background:#0f172a;color:#fff;padding:24px 32px}
h1{margin:0;font-size:26px}main{max-width:1100px;margin:0 auto;padding:24px}h2{margin:32px 0 12px;color:#c2410c}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}.c{background:#fff;border-radius:14px;box-shadow:0 1px 6px rgba(0,0,0,.08);overflow:hidden}
.c video{width:100%;display:block;background:#000}.c div{padding:10px 14px;font-weight:700}</style></head><body>
<header><h1>فيديوهات شرح النظام</h1></header><main>
${[...groups].map(([k, list]) => `<h2>${esc(k)}</h2><div class="grid">${list.map((s) => `<div class="c"><video controls preload="none" src="${s.id}.mp4"></video><div>${esc(s.title)}</div></div>`).join('')}</div>`).join('\n')}
</main></body></html>`;
fs.writeFileSync('out/site/index.html', html);
console.log('files', fs.readdirSync('out/site').length);
