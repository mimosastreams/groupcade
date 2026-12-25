// A host on a phone browser: can join their own game at any point, get back to it from the host screen, and
// sees drawings at full width. Runs every game against a running local site.
//   node plugin/tests/host-play-too.mjs http://127.0.0.1:8899 [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3]; if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const call = async (m, p, body, h = {}) => (await fetch(site + '/wp-json/groupcade/v1' + p, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) })).json();
const sketch = [{ c: '#1B1F3B', w: 10, p: '100,100,900,100,900,700,100,700,100,100' }, { c: '#FF6B4A', w: 40, p: '500,375' }];
const W = +(process.env.W || 390); // phone width
const browser = await pw.chromium.launch();
for (const [game, opts] of [['scribble', { rounds: 2, secs: 60 }], ['charades', { rounds: 2 }], ['baloney', {}], ['trivia', { mode: 'points' }], ['trivia', { mode: 'survive' }]]) {
  const tag = game + (opts.mode ? '-' + opts.mode : ''); console.log(tag);
  const room = await call('POST', '/rooms', { game, ...opts }), code = room.code, H = { 'X-Party-Host': room.host }, T = [];
  for (const name of ['Ana', 'Ben', 'Cy']) T.push({ 'X-Party-Token': (await call('POST', `/rooms/${code}/join`, { name })).token });
  const ctx = await browser.newContext({ viewport: { width: W, height: 664 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  const p = await ctx.newPage(), errs = []; p.on('pageerror', (e) => errs.push(e.message));
  await p.addInitScript(([c, h]) => localStorage.setItem('gc_host_' + c, h), [code, room.host]);
  const shot = (n) => OUT && p.screenshot({ path: path.join(OUT, `${tag}-${n}.png`), fullPage: true });
  await p.goto(`${site}/${game}/${code}/`); await p.waitForSelector('[data-act=start]');
  ok(await p.locator('.startplay').isVisible(), 'lobby: "I want to play too" is right above Start game'); await shot('1-lobby');
  await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H);
  if (game === 'scribble') {
    await p.waitForSelector('text=secret prompt');
    for (const t of T) await call('POST', `/rooms/${code}/action`, { type: 'draw', round: 1, strokes: sketch, done: 1 }, t);
    await call('POST', `/rooms/${code}/host`, { action: 'next' }, H);
    await p.waitForSelector('canvas.sk', { timeout: 20000 }); await p.waitForTimeout(500);
    const w = (await p.locator('canvas.sk').first().boundingBox()).width; ok(w > W * 0.78, `sketch is ${Math.round(w)}px wide on a ${W}px phone`);
  }
  const btn = p.locator('.playnow'); await btn.waitFor(); const label = await btn.innerText();
  ok(label === (tag === 'trivia-survive' ? 'Join for the next game' : 'I want to play too'), `mid-game button: "${label}"`);
  ok(!(await p.locator('.playnow-sm').isVisible()), 'only one of the two buttons shows');
  ok(await p.evaluate(() => Math.max(document.documentElement.scrollWidth, innerWidth) <= screen.width), 'nothing runs off the side'); await shot('2-host');
  await p.waitForSelector('.hosttools .gcs-obs');
  const tools = await p.evaluate(() => { const v = (e) => e.offsetParent !== null, r = [...document.querySelectorAll('.hosttools .btn')].filter(v), m = document.querySelector('main > .meta'); return { n: r.length, rows: new Set(r.map((e) => Math.round(e.getBoundingClientRect().top))).size, top: [...m.querySelectorAll('.btn')].filter(v).length, h: m.offsetHeight }; });
  ok(tools.n === 3 && tools.rows === 1, 'TV, OBS and End game are in one row under the game'); ok(!tools.top && tools.h < 45, 'the round line has no buttons and stays on one line');
  await btn.click(); await p.waitForSelector('#jn'); ok(await p.locator('[data-act=hostscreen]').isVisible(), 'join form has a way back to the host screen');
  await p.click('[data-act=hostscreen]'); await btn.waitFor(); await btn.click();
  await p.fill('#jn', 'Hosty'); await shot('3-join'); await p.click('#joinf .btn.go'); await p.waitForSelector('.hoststrip');
  await p.waitForTimeout(600); ok((await call('GET', `/rooms/${code}`, null, H)).players.some((x) => x.name === 'Hosty'), 'the host is in the game'); await shot('4-playing');
  await p.click('.hoststrip [data-act=hostscreen]'); await btn.waitFor(); ok((await btn.innerText()) === 'Back to playing', 'host screen offers "Back to playing"');
  await btn.click(); await p.waitForSelector('.hoststrip'); await p.waitForTimeout(400);
  ok((await call('GET', `/rooms/${code}`, null, H)).players.length === 4, 'back in as the same player, no second one');
  await p.click('.hoststrip [data-act=hostscreen]'); await btn.waitFor(); await p.setViewportSize({ width: 1280, height: 760 });
  ok(!(await btn.isVisible()) && await p.locator('.playnow-sm').isVisible(), 'laptop: small button in the top row'); ok(!(await p.locator('.hosttools').isVisible()) && await p.locator('main > .meta [data-act=end]').isVisible(), 'laptop: End game stays in the top row'); await p.waitForTimeout(300); await shot('5-laptop');
  ok(!errs.length, 'no page errors ' + errs.join('; ')); await ctx.close();
}
await browser.close(); console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
