// A new game in the same room starts with an empty drawing pad, even when the last game ended in round 1.
//   node plugin/tests/scribble-new-game.mjs http://127.0.0.1:8899
import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, '');
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const call = async (m, p, body, h = {}) => (await fetch(site + '/wp-json/groupcade/v1' + p, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) })).json();
const room = await call('POST', '/rooms', { game: 'scribble', rounds: 3, secs: 60 }), code = room.code, H = { 'X-Party-Host': room.host };
const host = (action) => call('POST', `/rooms/${code}/host`, { action, now: 1 }, H);
await call('POST', `/rooms/${code}/join`, { name: 'Ben' }); // Never draws, so the round stays open.
const browser = await pw.chromium.launch();
const p = await (await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })).newPage();
const errs = []; p.on('pageerror', (e) => errs.push(e.message));
const inked = () => p.evaluate(() => { const c = document.getElementById('pad'), d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let n = 0; for (let i = 0; i < d.length; i += 4) if (d[i + 3] && d[i] + d[i + 1] + d[i + 2] < 600) n++; return n; });
const draw = async () => { const b = await p.locator('#pad').boundingBox(); await p.mouse.move(b.x + 40, b.y + 40); await p.mouse.down(); await p.mouse.move(b.x + 200, b.y + 150, { steps: 5 }); await p.mouse.up(); };
const word = () => p.locator('.drawword').innerText();
await p.goto(`${site}/join/${code}/`); await p.fill('#jn', 'Ana'); await p.click('#joinf .btn.go'); await p.waitForSelector('text=Waiting for the host');

await host('start'); await p.waitForSelector('#pad');
ok((await inked()) === 0, 'game 1: the pad starts empty');
await draw(); ok((await inked()) > 0, 'game 1: drew something');
const w1 = await word(); await p.waitForTimeout(2500);
ok((await inked()) > 0, 'game 1: the drawing stays up while polls come in');
await host('end'); await p.waitForSelector('#pad', { state: 'detached' });

await host('start'); await p.waitForSelector('#pad');
ok((await word()) !== w1, 'game 2: a new prompt'); ok((await inked()) === 0, 'game 2: the pad starts empty after an unsent drawing');
await draw(); await p.click('[data-act=drawdone]'); await p.waitForSelector('text=Sent! Nice work');
await p.click('[data-act=redraw]'); await p.waitForSelector('#pad'); ok((await inked()) > 0, 'game 2: "Keep drawing" keeps the drawing');
await p.click('[data-act=drawdone]'); await p.waitForSelector('text=Sent! Nice work');
await host('end'); await p.waitForSelector('text=Sent! Nice work', { state: 'detached' });

await host('start'); await p.waitForSelector('#pad');
ok((await inked()) === 0, 'game 3: the pad starts empty after a sent drawing');
// The phone saves the sketch by itself every few seconds; that must still run after a sent one.
const saved = p.waitForRequest((r) => r.method() === 'POST' && r.url().includes('/action'), { timeout: 12000 }).catch(() => null);
await draw(); ok(!!(await saved), 'game 3: the drawing is saved without tapping "I\'m done"');

// Tapping "I'm done" while a save is on its way: it goes right after, also when that save fails.
for (const fails of [false, true]) {
  await host('end'); await p.waitForSelector('#pad', { state: 'detached' }); await host('start'); await p.waitForSelector('#pad');
  let n = 0; const slow = async (r) => { if (n++) return r.continue(); await new Promise((f) => setTimeout(f, 1500)); return fails ? r.abort() : r.continue(); };
  await p.route(/\/action/, slow); const saving = p.waitForRequest(/\/action/);
  await draw(); await saving; await p.click('[data-act=drawdone]');
  ok(await p.waitForSelector('text=Sent! Nice work', { timeout: 8000 }).then(() => true, () => false), `"I'm done" works during a ${fails ? 'failing' : 'slow'} save`);
  await p.unroute(/\/action/, slow);
}
ok(!errs.length, 'no page errors ' + errs.join('; '));
await browser.close(); console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
