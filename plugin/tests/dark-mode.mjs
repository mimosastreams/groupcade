// Dark mode on phones and the host's screen, in every game, against a running local site: the moon/sun button,
// remembering the pick, readable text, the top bar fitting small phones, the app bridge, and the TV staying as it was.
//   node plugin/tests/dark-mode.mjs http://127.0.0.1:8899 [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3]; if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const call = async (m, p, body, h = {}) => (await fetch(site + '/wp-json/groupcade/v1' + p, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) })).json();
const browser = await pw.chromium.launch();
async function open(url, { w = 390, h = 720, scheme = 'dark', ls = {}, app } = {}) {
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, colorScheme: scheme, isMobile: w < 800, hasTouch: w < 800 });
  const p = await ctx.newPage(); p.errs = []; p.on('pageerror', (e) => p.errs.push(e.message));
  await p.addInitScript(([l, a]) => { for (const k in l) if (localStorage.getItem(k) === null) localStorage.setItem(k, l[k]); if (a) { window.GROUPCADE_APP = a; window.sent = []; window.ReactNativeWebView = { postMessage: (m) => window.sent.push(JSON.parse(m)) }; } }, [ls, app]);
  await p.goto(site + url); await p.waitForTimeout(900); return p;
}
const isDark = (p) => p.evaluate(() => document.documentElement.classList.contains('dark'));
// Text that is too close to its background (4.5:1, or 3:1 for big text). Faded things (opacity) are skipped.
const faint = (p) => p.evaluate(() => {
  const rgb = (s) => (s.match(/[\d.]+/g) || []).map(Number), lum = (c) => { const f = c.slice(0, 3).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * f[0] + 0.7152 * f[1] + 0.0722 * f[2]; };
  const out = [], walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walk.nextNode()) {
    const t = walk.currentNode.textContent.trim(), el = walk.currentNode.parentElement; if (!t || /^(SCRIPT|STYLE|TEMPLATE)$/.test(el.tagName)) continue;
    const r = el.getBoundingClientRect(), cs = getComputedStyle(el); if (!r.width || cs.visibility === 'hidden' || !parseFloat(cs.fontSize) || /\p{Extended_Pictographic}/u.test(t)) continue;
    let bg = null, skip = false; for (let e = el; e; e = e.parentElement) { const s = getComputedStyle(e); if (s.opacity < 1) skip = true; const c = rgb(s.backgroundColor); if (!bg && (c.length < 4 || c[3] > 0.95) && s.backgroundColor !== 'rgba(0, 0, 0, 0)') bg = c; }
    if (skip) continue; const a = lum(rgb(cs.color)), b = lum(bg || [255, 255, 255]), k = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    if (k < (parseFloat(cs.fontSize) >= 19 ? 3 : 4.5)) out.push(`"${t.slice(0, 24)}" ${k.toFixed(1)}`);
  }
  return [...new Set(out)];
});
await Promise.all(['trivia', 'baloney', 'scribble', 'charades'].map(async (game) => {
  const room = await call('POST', '/rooms', { game, rounds: 2 }), code = room.code, H = { 'X-Party-Host': room.host }, T = [];
  for (const name of ['Ana', 'Ben', 'Cy']) T.push((await call('POST', `/rooms/${code}/join`, { name })).token);
  const url = `/${game}/${code}/`, host = { ['gc_host_' + code]: room.host };
  const S = { join: await open(url), player: await open(url + '?play=1', { ls: { ['gc_tok_' + code]: T[0] } }), host: await open(url, { ls: host }), laptop: await open(url, { w: 1200, ls: host }) };
  const check = async (when) => { for (const k in S) { const f = await faint(S[k]); ok((await isDark(S[k])) && !f.length, `${game} ${when}, ${k}: dark and readable ${f.join(', ')}`); if (OUT) await S[k].screenshot({ path: path.join(OUT, `${game}-${when}-${k}.png`), fullPage: true }); } };
  await check('lobby');
  await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H); await S.host.waitForTimeout(1800); await check('playing');
  await call('POST', `/rooms/${code}/host`, { action: 'end' }, H); await S.host.waitForTimeout(1800); await check('end');
  for (const k in S) ok(!S[k].errs.length, `${game} ${k}: no page errors ${S[k].errs.join('; ')}`);
  for (const w of [320, 360, 390, 440]) { const p = await open(url, { w, ls: host }); ok(await p.evaluate((max) => { document.querySelector('.top .pill b').textContent = 'WMWMWM'; return document.documentElement.scrollWidth <= max && document.querySelector('#gcfx-btn').getBoundingClientRect().right <= max; }, w), `${game}: the host's top bar fits a ${w}px phone, even with the widest code`); await p.context().close(); }
  const tv = await open(`/tv/${code}/`, { w: 1280 }); ok(!(await isDark(tv)) && !(await tv.locator('#gcdk').count()), `${game}: the TV page has no dark mode or button`);
}));
let p = await open('/trivia/', { scheme: 'light' });
ok(!(await isDark(p)), 'a phone in light mode starts light');
await p.click('#gcdk'); ok(await isDark(p), 'the moon button turns dark mode on');
await p.reload(); ok(await isDark(p), 'and it is remembered');
await p.goto(site + '/charades/'); ok(await isDark(p), 'in the other games too');
await p.click('#gcdk'); await p.emulateMedia({ colorScheme: 'dark' }); await p.reload(); ok(!(await isDark(p)), 'picking light beats a phone in dark mode');
p = await open('/trivia/', { scheme: 'light', app: { theme: 'dark' } });
ok(await isDark(p), 'inside the app: follows the app'); await p.click('#gcdk');
ok((await p.evaluate(() => window.sent)).some((m) => m.groupcade && m.type === 'theme' && m.theme === 'light'), 'inside the app: the button tells the app');
await p.evaluate(() => window.groupcadeTheme('dark')); ok(await isDark(p), 'inside the app: the app can switch the page');
await browser.close(); console.log(bad ? `${bad} problems` : 'all ok'); process.exit(bad ? 1 : 0);
