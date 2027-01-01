// The TV help page (/tv-help/): every setup has its steps and a video that plays, it fits a phone, and the links to it work.
//   node plugin/tests/tv-help.mjs http://127.0.0.1:8899 [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3]; if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
// CHROME_ARGS and CHANNEL let a site on another address answer as groupcade.com; Google Chrome plays H.264, plain Chromium may not.
const b = await pw.chromium.launch({ channel: process.env.CHANNEL || undefined, args: (process.env.CHROME_ARGS || '').split(' ').filter(Boolean) });
for (const [name, width, height] of [['phone', 390, 844], ['small phone', 320, 640], ['tablet', 768, 1024], ['laptop', 1280, 800]]) {
  const p = await b.newPage({ viewport: { width, height } }), errs = []; p.on('pageerror', (e) => errs.push(e.message));
  const r = await p.goto(site + '/tv-help/'); ok(r.status() === 200, `${name}: opens`);
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name}: nothing runs off the side`);
  ok(await p.locator('.tvset').count() === 7 && await p.locator('.tvset video').count() === 7 && await p.locator('.tvset ol').count() === 7, `${name}: 7 setups, each with steps and a video`);
  ok(await p.evaluate(() => [...document.querySelectorAll('.tvset')].every((s) => s.children.length === 2)), `${name}: no stray blocks in the setups`);
  ok(await p.evaluate(() => [...document.querySelectorAll('.tvhelp a[href^="#"]')].every((a) => document.querySelector(a.getAttribute('href')))), `${name}: every setup link has a place to go`);
  ok(!/\[gc_/.test(await p.locator('.prose').innerText()), `${name}: no shortcode left showing`);
  ok(!errs.length, `${name}: no page errors ${errs.join('; ')}`);
  if (name === 'laptop') {
    const v = await p.evaluate(() => Promise.all([...document.querySelectorAll('.tvset video')].map(async (v) => { v.muted = true; const img = await fetch(v.poster); try { await v.play(); } catch (e) { return 'no play: ' + e.message; } await new Promise((r) => setTimeout(r, 600)); v.pause(); return img.ok && v.currentTime > 0 && v.videoWidth === 720 && v.duration > 30 ? 'ok' : `t=${v.currentTime} w=${v.videoWidth}`; })));
    ok(v.every((x) => x === 'ok'), 'all 7 videos play and have a cover picture: ' + v.join(', ')); await p.reload();
  }
  if (OUT) await p.screenshot({ path: path.join(OUT, name.replace(' ', '-') + '.png'), fullPage: true }); await p.close();
}
await Promise.all(['trivia', 'baloney', 'scribble', 'charades'].map(async (game) => {
  const p0 = await b.newPage(); await p0.goto(site + '/tv-help/');
  const room = await p0.evaluate(async (game) => (await fetch('/wp-json/groupcade/v1/rooms', { method: 'POST', headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json' }, body: JSON.stringify({ game }) })).json(), game); await p0.close();
  for (const app of [0, 1]) {
    const ctx = await b.newContext({ viewport: { width: 390, height: 700 } }), p = await ctx.newPage();
    await p.addInitScript(([c, h, a]) => { localStorage.setItem('gc_host_' + c, h); if (a) window.GROUPCADE_APP = { tv: true, os: 'ios' }; }, [room.code, room.host, app]);
    await p.goto(`${site}/${game}/${room.code}/`); await p.locator('[data-act=tvsheet]').first().click(); const a = p.locator('#sheet a[href*="/tv-help/"]');
    if (app) ok(await a.count() === 0, `${game}: no link in the app, which has its own steps`);
    else { ok(await a.isVisible() && await a.getAttribute('target') === '_blank', `${game}: Show on TV links to the help in a new tab`); if (OUT && game === 'trivia') await p.screenshot({ path: path.join(OUT, 'sheet.png') }); }
    await ctx.close();
  }
}));
const s = await b.newPage(); await s.goto(site + '/support/'); ok(await s.locator('.prose a[href="/tv-help/"]').count() === 1, 'Support links to it'); ok(await s.locator('footer a[href*="/tv-help/"]').count() === 1, 'the footer links to it');
await b.close(); console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
