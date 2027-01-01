// The "Go!" screen never traps anyone: not on the join form, and not on a phone whose room check got no answer.
//   node plugin/tests/stuck-go.mjs http://127.0.0.1:8899
import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, '');
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const call = async (m, p, body, h = {}) => (await fetch(site + '/wp-json/groupcade/v1' + p, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) })).json();
const browser = await pw.chromium.launch();
const open = async (code) => { const p = await (await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })).newPage(); await p.goto(`${site}/join/${code}/`); await p.waitForSelector('#jn'); return p; };
const up = (p) => p.locator('#gcgo').isVisible();
const phase = (p) => p.evaluate(() => GCHooks.S.st && GCHooks.S.st.phase);
await Promise.all(['trivia', 'baloney', 'scribble', 'charades'].map(async (game) => {
  const r = await call('POST', '/rooms', { game }), code = r.code;
  for (const name of ['Ben', 'Cy']) await call('POST', `/rooms/${code}/join`, { name });
  const ana = await open(code); await ana.fill('#jn', 'Ana'); await ana.click('#joinf .btn.go'); await ana.waitForSelector('#jn', { state: 'detached' });
  await call('POST', `/rooms/${code}/host`, { action: 'start' }, { 'X-Party-Host': r.host });
  await ana.waitForFunction(() => document.body.classList.contains('gcgo')); ok(true, `${game}: the countdown shows for a player in the room`);

  // Someone opens the invite during the countdown.
  const late = await open(code); await late.waitForFunction(() => GCHooks.S.st); await late.waitForTimeout(300);
  ok(!(await up(late)), `${game}: no countdown over the join form`);
  await late.fill('#jn', 'Dee'); ok(await late.click('#joinf .btn.go', { timeout: 3000 }).then(() => true, () => false), `${game}: can tap Join during the countdown`);

  // Ana's phone loses its next checks: they're sent, and no answer ever comes.
  let hang = true; await ana.route(/\/rooms\/\w+\?/, (route) => { if (!hang) route.continue(); });
  await ana.waitForFunction(() => document.querySelector('#gcgo .n').textContent === 'Go!', null, { timeout: 15000 });
  const lifted = await ana.waitForFunction(() => !document.body.classList.contains('gcgo'), null, { timeout: 7000 }).then(() => true, () => false);
  ok(lifted, `${game}: "Go!" lifts by itself when the room doesn't answer`);
  hang = false; // Back online. Only a new check can notice.
  await ana.waitForFunction(() => GCHooks.S.st.phase !== 'lobby', null, { timeout: 12000 }).catch(() => {});
  ok((await phase(ana)) !== 'lobby' && !(await up(ana)), `${game}: the phone catches up with the game by itself`);
  ok((await phase(late)) !== 'lobby' && !(await up(late)), `${game}: the late joiner is in the game`);
}));
await browser.close(); console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
