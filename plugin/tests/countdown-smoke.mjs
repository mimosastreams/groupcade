// The 10 second countdown before a game, against a running site, in every game.
//   node plugin/tests/countdown-smoke.mjs http://127.0.0.1:8899 [shots dir]
import { createRequire } from 'module'; import { execSync } from 'child_process';
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3];
const base = site + '/wp-json/groupcade/v1';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;
const ok = (c, m) => { console.log((c ? '  ok   ' : '  FAIL ') + m); if (!c) failures++; };
async function call(method, path, body, headers = {}) {
  const h = { 'X-Groupcade': '1', ...headers }; if (body) h['Content-Type'] = 'application/json';
  const r = await fetch(base + path, { method, headers: h, body: body ? JSON.stringify(body) : undefined });
  return { status: r.status, j: await r.json().catch(() => ({})) };
}
const first = { trivia: 'cat', baloney: 'cat', scribble: 'draw', charades: 'ready' };
async function run(game) {
  const made = await call('POST', '/rooms', { game }); const code = made.j.code, H = { 'X-Party-Host': made.j.host };
  const host = (action, extra = {}) => call('POST', `/rooms/${code}/host`, { action, ...extra }, H);
  const st = () => call('GET', `/rooms/${code}`).then((r) => r.j);
  ok((await host('start')).status === 409 && !(await st()).go, `${game}: no countdown in an empty room`);
  const P = { 'X-Party-Token': (await call('POST', `/rooms/${code}/join`, { name: 'Ana' })).j.token };
  if (game === 'charades') {
    ok((await host('start')).status === 409 && !(await st()).go, `${game}: no countdown with one player`);
    await call('POST', `/rooms/${code}/join`, { name: 'Cal' });
  }
  let s = (await host('start')).j;
  ok(s.phase === 'lobby' && s.go - s.now > 9000 && s.go - s.now <= 10000 && s.t1 === s.go, `${game}: Start counts down from 10`);
  await host('hold'); s = await st();
  ok(s.phase === 'lobby' && !s.go, `${game}: Cancel stops it`);
  s = (await host('start')).j; const go = s.go;
  await sleep(1200);
  s = (await host('start')).j;
  ok(s.phase === 'lobby' && s.go === go, `${game}: pressing Start twice doesn't restart or skip it`);
  const late = await call('POST', `/rooms/${code}/join`, { name: 'Ben' });
  ok(late.status === 200, `${game}: people can join during the countdown`);
  while (Date.now() < go - 700) await sleep(100);
  ok((await st()).phase === 'lobby', `${game}: still waiting just before 0`);
  await sleep(1000); s = await st();
  ok(s.phase === first[game] && !s.go && s.round === 1, `${game}: starts by itself at 0 (${s.phase})`);
  const ben = (await call('GET', `/rooms/${code}`, null, { 'X-Party-Token': late.j.token })).j;
  ok(ben.me && !ben.gone && (game !== 'trivia' || ben.me.alive), `${game}: the late joiner plays`);
  await host('end'); await host('again'); s = (await host('start')).j;
  ok(s.phase === 'lobby' && s.go > s.now, `${game}: Play again counts down too`);
  s = (await host('start', { now: 1 })).j;
  ok(s.phase === first[game], `${game}: Start now skips the wait`);
}
async function shots() {
  const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
  const made = await call('POST', '/rooms', { game: 'scribble' }), code = made.j.code;
  const tok = (await call('POST', `/rooms/${code}/join`, { name: 'Ana' })).j.token;
  const b = await pw.chromium.launch();
  const open = async (path, vp, ls) => { const c = await b.newContext({ viewport: vp }); const p = await c.newPage(); p.on('pageerror', (e) => ok(false, 'page error: ' + e.message)); await p.addInitScript((o) => { for (const k in o) localStorage.setItem(k, o[k]); }, ls); await p.goto(site + path, { waitUntil: 'commit' }); return p; };
  const pages = { tv: await open(`/tv/${code}/`, { width: 1280, height: 720 }, {}), phone: await open(`/scribble/${code}/`, { width: 390, height: 700 }, { ['gc_tok_' + code]: tok }), host: await open(`/scribble/${code}/`, { width: 390, height: 700 }, { ['gc_host_' + code]: made.j.host }) };
  await sleep(4000);
  await pages.host.click('[data-act=start]');
  await sleep(3500);
  for (const k in pages) { const t = await pages[k].evaluate(() => document.querySelector('#gcgo .n').offsetParent !== null && document.querySelector('#gcgo .n').textContent); ok(+t >= 4 && +t <= 8, `${k} screen shows ${t}`); if (OUT) await pages[k].screenshot({ path: `${OUT}/count-${k}.png` }); }
  ok(!(await pages.phone.isVisible('[data-go=now]')), 'players get no Start now button');
  await pages.host.click('[data-go=now]'); await sleep(2500);
  for (const k in pages) ok(!(await pages[k].evaluate(() => document.body.classList.contains('gcgo'))), `${k}: the countdown is gone once the game starts`);
  // Scribble Squad: everyone done drawing, then a shorter countdown before the guessing.
  await call('POST', `/rooms/${code}/action`, { type: 'draw', round: 1, strokes: [{ c: '#1B1F3B', w: 10, p: '100,100,900,100,900,700,100,700,100,100' }], done: true }, { 'X-Party-Token': tok });
  for (let i = 0; i < 40 && (await call('GET', `/rooms/${code}`)).j.phase !== 'show'; i++) await sleep(100);
  await sleep(2100); // Phones check every 2 seconds while drawing.
  for (const k in pages) { const t = await pages[k].evaluate(() => document.body.classList.contains('gcgo') && document.querySelector('#gcgo .t').textContent + ' ' + document.querySelector('#gcgo .n').textContent); ok(/^Pencils down.* [2-4]$/.test(t), `${k} before the guessing: ${t}`); if (OUT) await pages[k].screenshot({ path: `${OUT}/guess-${k}.png` }); }
  ok(await pages.host.isVisible('[data-go=now]') && !(await pages.host.isVisible('[data-go=hold]')), 'the host can start the guessing now, with no Cancel');
  const go2 = (await call('GET', `/rooms/${code}`)).j;
  const t = Date.now();
  const [res] = await Promise.all([pages.host.waitForResponse((r) => r.url().includes('/host')), pages.host.click('[data-go=now]')]);
  console.log(`       (the server took ${Date.now() - t} ms, HTTP ${res.status()})`);
  await sleep(1500);
  const g = (await call('GET', `/rooms/${code}`)).j;
  ok(g.phase === 'show' && !g.go && g.t1 - g.t0 === 45000, `Start now opens the guessing with the full time (${go2.phase} ${go2.go - go2.now} left, then ${g.phase} ${g.go} ${g.t1 - g.t0})`);
  for (const k in pages) ok(!(await pages[k].evaluate(() => document.body.classList.contains('gcgo'))), `${k}: the guessing is on screen`);
  if (OUT) { await sleep(2500); await pages.tv.screenshot({ path: `${OUT}/guess-tv-after.png` }); }
  await b.close();
}
await Promise.all([...Object.keys(first).map(run), shots()]);
console.log(failures ? `\n${failures} FAILED` : '\nall ok'); process.exit(failures ? 1 : 0);
