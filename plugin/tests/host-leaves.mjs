// The host leaves: the room closes, and every player lands on the code screen. Every game, against a running local site.
//   node plugin/tests/host-leaves.mjs http://127.0.0.1:8899 [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3]; if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const call = async (m, p, body, h = {}) => { const r = await fetch(site + '/wp-json/groupcade/v1' + p, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) }); return { status: r.status, ...(await r.json()) }; };
const browser = await pw.chromium.launch();
async function open(url, ls = {}, { w = 390, app } = {}) {
  const ctx = await browser.newContext({ viewport: { width: w, height: 760 }, isMobile: w < 800, hasTouch: w < 800, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); p.errs = []; p.on('pageerror', (e) => p.errs.push(e.message));
  await p.addInitScript(([l, a]) => { if (!sessionStorage.seeded) { sessionStorage.seeded = 1; for (const k in l) localStorage.setItem(k, l[k]); } if (a) { window.GROUPCADE_APP = a; window.sent = []; window.ReactNativeWebView = { postMessage: (m) => window.sent.push(JSON.parse(m)) }; } }, [ls, app]);
  await p.goto(site + url); await p.waitForTimeout(700); return p;
}
const shot = (p, n) => OUT && p.screenshot({ path: path.join(OUT, n + '.png') });
const onCode = (p) => p.waitForFunction(() => { const c = document.querySelector('#jc'); return c && c.type !== 'hidden' && c.offsetParent && !c.value && /host left/i.test(document.body.innerText); }, null, { timeout: 8000 }).then(() => true, () => false);
async function setup(game, playing) {
  const r = await call('POST', '/rooms', { game, rounds: 3 }), H = { 'X-Party-Host': r.host }, T = [];
  for (const name of ['Ana', 'Ben', 'Cy']) T.push((await call('POST', `/rooms/${r.code}/join`, { name })).token);
  if (playing) await call('POST', `/rooms/${r.code}/host`, { action: 'start', now: 1 }, H);
  return { ...r, H, T, url: `/${game}/${r.code}/`, hls: { ['gc_host_' + r.code]: r.host } };
}
for (const game of ['trivia', 'baloney', 'scribble', 'charades']) {
  // Mid-game, by the logo.
  let r = await setup(game, true);
  const host = await open(r.url, r.hls), ana = await open(r.url, { ['gc_tok_' + r.code]: r.T[0], gc_name: 'Ana' }), tv = await open(`/tv/${r.code}/`, {}, { w: 1280 });
  await host.reload(); await host.waitForTimeout(600);
  ok((await call('GET', `/rooms/${r.code}`)).status === 200, `${game}: a host refresh keeps the room open`);
  await host.click('#home-link'); ok(await host.isVisible('#gcleave'), `${game}: leaving asks first`); await shot(host, game + '-ask');
  await host.click('[data-l=no]'); ok((await call('GET', `/rooms/${r.code}`)).status === 200 && await host.evaluate(() => !document.querySelector('#gcleave')), `${game}: Stay keeps the room`);
  await host.click('#home-link'); await host.click('[data-l=yes]');
  ok(await onCode(ana), `${game}: a player mid-game lands on the code screen`); await shot(ana, game + '-player');
  const gone = await call('GET', `/rooms/${r.code}`); ok(gone.status === 404 && gone.code === 'closed', `${game}: the room is closed`);
  await tv.waitForTimeout(1500); ok(await tv.isVisible('#tvf'), `${game}: the TV goes back to asking for a code`);
  ok(await host.evaluate((c) => !localStorage.getItem('gc_host_' + c), r.code) && await host.isVisible('[data-act=create]'), `${game}: the host is back on the game's start page`);
  // The player types the next room's code, for another game.
  const other = game === 'trivia' ? 'baloney' : 'trivia', n = await setup(other, false);
  await ana.fill('#jc', 'ZZZZZZ'); await ana.click('#joinf .btn.go'); await ana.waitForTimeout(600); ok(await ana.isVisible('#jc') && /No game with that code/.test(await ana.innerText('body')), `${game}: a wrong code can be fixed right there`);
  await ana.fill('#jc', n.code); await ana.click('#joinf .btn.go'); await ana.waitForURL(`**/${other}/${n.code}/**`, { timeout: 8000 }).catch(() => {}); await ana.waitForTimeout(600);
  ok((await call('GET', `/rooms/${n.code}`)).players.length === 4 && /Leave room/i.test(await ana.innerText('body')), `${game}: the next room's code works, in another game`);
  // Lobby and end screen buttons, and a player whose phone was asleep.
  const lob = await open(n.url, n.hls), late = await open(n.url, { ['gc_tok_' + n.code]: n.T[1] });
  await shot(lob, other + '-lobby'); await lob.click('#app [data-act=leave]'); await lob.click('[data-l=yes]'); ok(await onCode(late), `${other}: leaving from the lobby`);
  await late.goto(site + `/join/${n.code}/`); await late.waitForTimeout(600); ok(/host left/i.test(await late.innerText('body')), `${other}: an old link says the host left`);
  r = await setup(game, true); await call('POST', `/rooms/${r.code}/host`, { action: 'end' }, r.H);
  const end = await open(r.url, r.hls), cy = await open(r.url, { ['gc_tok_' + r.code]: r.T[2] }, { app: { os: 'ios' } });
  await shot(end, game + '-end'); await end.click('[data-act=newroom]'); await end.click('[data-l=yes]'); ok(await onCode(cy), `${game}: New room on the end screen`);
  ok((await cy.evaluate(() => window.sent)).some((m) => m.type === 'closed' && m.msg), `${game}: the app is told`);
  // A host who also plays; and a player leaving alone.
  r = await setup(game, false); const both = await open(r.url + '?play=1', { ...r.hls, ['gc_tok_' + r.code]: r.T[0] }), ben = await open(r.url + '?play=1', { ['gc_tok_' + r.code]: r.T[1] }), c2 = await open(r.url + '?play=1', { ['gc_tok_' + r.code]: r.T[2] });
  await ben.click('#app [data-act=leave]'); await ben.waitForTimeout(400); ok((await call('GET', `/rooms/${r.code}`)).players.length === 2 && !(await ben.$('#gcleave')), `${game}: a player leaving doesn't close the room`);
  await both.context().setOffline(true); await both.click('#app [data-act=leave]'); await both.click('[data-l=yes]'); await both.waitForTimeout(300); ok(/Could not close/.test(await both.innerText('#gcleave')), `${game}: no connection says so`);
  await both.context().setOffline(false); await both.click('[data-l=yes]'); ok(await onCode(c2), `${game}: a host who plays leaves`);
  ok((await call('POST', `/rooms/${r.code}/host`, { action: 'close' }, { 'X-Party-Host': 'nope' })).status === 404, `${game}: closed stays closed`);
  for (const p of [host, ana, tv, lob, late, end, cy, both, ben, c2]) { ok(!p.errs.length, `${game}: no page errors ${p.errs.join('; ')}`); await p.context().close(); }
}
const x = await setup('trivia', false); ok((await call('POST', `/rooms/${x.code}/host`, { action: 'close' }, { 'X-Party-Host': 'nope' })).status === 403, 'only the host can close a room');
await browser.close(); console.log(bad ? `${bad} problems` : 'all ok'); process.exit(bad ? 1 : 0);
