// Things that go wrong at a real party: double taps, people leaving, phones falling asleep, a refresh mid-drawing,
// small phones, no signal. Also checks the stats notes. Needs gc-test-helpers.php as a mu-plugin.
//   node plugin/tests/robust.mjs http://127.0.0.1:8899
import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, '');
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const http = async (m, u, body, h = {}) => { const r = await fetch(site + '/wp-json/' + u, { method: m, headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json', ...h }, body: body && JSON.stringify(body) }); return { status: r.status, ...(await r.json()) }; };
const call = (m, p, body, h) => http(m, 'groupcade/v1' + p, body, h);
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const sketch = [{ c: '#1B1F3B', w: 10, p: '100,100,900,100' }];
async function room(game, names, opts = {}) {
  const r = await call('POST', '/rooms', { game, ...opts }), code = r.code, H = { 'X-Party-Host': r.host }, T = {};
  for (const name of names) T[name] = { 'X-Party-Token': (await call('POST', `/rooms/${code}/join`, { name })).token };
  const x = { code, H, T, st: (h = H) => call('GET', `/rooms/${code}`, null, h), host: (action, more = {}) => call('POST', `/rooms/${code}/host`, { action, ...more }, H),
    act: (who, type, more = {}) => call('POST', `/rooms/${code}/action`, { type, ...more }, T[who]), leave: (who) => call('POST', `/rooms/${code}/leave`, {}, T[who]),
    sleep: (name) => http('POST', 'gctest/v1/sleep', { code, name }), stats: () => http('GET', 'gctest/v1/stats?code=' + code),
    until: async (phase, ms = 15000) => { const end = Date.now() + ms; let s; do { s = await x.st(); if (s.phase === phase) return s; await wait(250); } while (Date.now() < end); return s; } };
  await x.host('start', { now: 1 }); return x;
}
const jobs = {
  async trivia() {
    const r = await room('trivia', ['Ana', 'Ben', 'Cy'], { mode: 'points', rounds: 10 }); await r.until('q');
    for (const n of ['Ana', 'Ben']) await r.act(n, 'answer', { round: 1, choice: 1 });
    ok((await r.st()).phase === 'q', 'trivia: waits while someone is still thinking');
    await r.leave('Cy'); ok((await r.st()).phase === 'rev', 'trivia: moves on when the last one thinking leaves');
    const rev = await r.st(); ok(rev.over === false, 'trivia: knows this is not the last round');
    await r.host('next', { t0: rev.t0 }); await r.until('q');
    await r.sleep('Ben'); await r.act('Ana', 'answer', { round: 2, choice: 1 });
    ok((await r.st()).phase === 'rev', 'trivia: doesn\'t wait for a phone that\'s asleep');
    const h = await r.st(), p = await r.st(r.T.Ana); ok(h.players.find((x) => x.name === 'Ben').z === 1 && !p.players.some((x) => x.z), 'the host sees whose phone is asleep, players don\'t');
    await r.st(r.T.Ben); ok(!(await r.st()).players.some((x) => x.z), 'a phone that wakes up counts again');
    await r.host('end'); const s = await r.stats();
    ok(s.match.end_phase === 'rev' && +s.match.quits === 1 && +s.match.status === 2, 'stats: where the host ended it, and who left');
    ok(s.room.src === 'app' && +s.room.joins === 3 && +s.room.first_join > 0, 'stats: where the room came from and the first join');
  },
  async baloney() {
    const r = await room('baloney', ['Ana', 'Ben', 'Cy'], { rounds: 5 }); await r.until('write');
    await r.act('Ana', 'fake', { round: 1, text: 'a tiny hat' }); await r.act('Ben', 'fake', { round: 1, text: 'forty geese' });
    await r.host('kick', { player: (await r.st()).players.find((x) => x.name === 'Cy').id });
    const v = await r.st(); ok(v.phase === 'vote', 'baloney: moves on when the last writer is removed');
    await r.host('next', { t0: v.t0 }); const rev = await r.st(); ok(rev.phase === 'rev', 'baloney: Next ends the vote');
    const two = await Promise.all([r.host('next', { t0: rev.t0 }), r.host('next', { t0: rev.t0 })]); await r.st(); await r.host('next', { t0: rev.t0 });
    ok(two.every((x) => x.status === 200) && (await r.st()).phase === 'board', 'baloney: tapping Next three times skips one step, not three');
    await r.host('next'); ok((await r.st()).phase !== 'board', 'baloney: Next from an older app (no t0) still works');
  },
  async scribble() {
    const r = await room('scribble', ['Ana', 'Ben', 'Cy', 'Dee'], { rounds: 1 });
    for (const n of ['Ana', 'Ben', 'Cy']) await r.act(n, 'draw', { round: 1, strokes: sketch, done: 1 });
    await r.leave('Dee'); let s = await r.st(); ok(s.phase === 'show', 'scribble: moves on when the last one drawing leaves');
    await r.host('next', { t0: s.t0 }); s = await r.st();
    const artist = s.cur.artist, others = ['Ana', 'Ben', 'Cy'].filter((n) => n !== artist), word = (await r.st(r.T[artist])).cur.word;
    // A right guess and host taps at the same moment: the guess must not get lost.
    await Promise.all([r.act(others[0], 'guess', { round: 1, k: 0, text: word }), ...[1, 2, 3].map((i) => r.host('rename', { player: s.players.find((x) => x.name === artist).id, name: artist }))]);
    s = await r.st(); ok(s.cur.got.length === 1, 'scribble: a right guess survives host taps at the same moment');
    ok((await r.act(others[0], 'guess', { round: 1, k: 0, text: word })).status === 409, 'scribble: nobody scores the same sketch twice');
    await r.leave(others[1]); s = await r.st(); ok(s.phase === 'srev', 'scribble: shows the answer when the last one guessing leaves');
    const pr = (await r.stats()).prompts.find((x) => x.game === 'scribble' && x.prompt === word); ok(pr && +pr.got >= 1 && +pr.shown >= 1, 'stats: how often a prompt is guessed');
  },
  async charades() {
    const r = await room('charades', ['Ana', 'Ben', 'Cy', 'Dee'], { rounds: 1 }); let s = await r.until('ready'); const first = s.cur.actor;
    await r.leave(first); s = await r.st(); ok(s.phase === 'ready' && s.cur.actor !== first, 'charades: the next one is up when the actor leaves');
    await r.act(s.cur.actor, 'go', { turn: s.cur.turn }); ok((await r.st()).phase === 'show', 'charades: acting');
    const left = ['Ana', 'Ben', 'Cy', 'Dee'].filter((n) => n !== first && n !== s.cur.actor);
    await r.sleep(left[0]); await r.leave(s.cur.actor); s = await r.st(); ok(s.phase === 'srev', 'charades: shows the answer when the actor leaves mid-turn');
    await r.host('next', { t0: s.t0 }); ok((await r.st()).cur.actor === left[1], 'charades: someone whose phone is asleep goes last');
    await r.host('next'); s = await r.st(); ok(s.phase !== 'ready' || s.cur.actor === left[0], 'charades: and still gets a turn');
  },
  async phones() {
    const browser = await pw.chromium.launch();
    const open = async (w, h, url, init) => { const p = await (await browser.newContext({ viewport: { width: w, height: h }, isMobile: w < 600, hasTouch: w < 600 })).newPage(); if (init) await p.addInitScript(init[0], init[1]); await p.goto(site + url); return p; };
    const r = await call('POST', '/rooms', { game: 'scribble' }), code = r.code, H = { 'X-Party-Host': r.host };
    const tv = await open(1280, 720, `/tv/${code}/`), tv4 = await open(1024, 768, `/tv/${code}/`);
    for (const t of [tv, tv4]) {
      await t.waitForSelector('#qr'); await t.evaluate(() => document.body.classList.add('gcfx-locked', 'gcfx-lobby')); await t.waitForTimeout(400);
      const hit = await t.evaluate(() => { const b = (s) => document.querySelector(s).getBoundingClientRect(), x = (a, c) => a.left < c.right && c.left < a.right && a.top < c.bottom && c.top < a.bottom, q = b('#qr'); document.body.classList.add('gcfx-locked'); const all = [...document.querySelectorAll('.tiles span,.pcard,h1,h2,.tvlogo svg,#app .logo svg')].map((e) => e.getBoundingClientRect()); return [x(b('#gcfx-tip'), q) || x(b('#gcfx-btn'), q), all.some((e) => x(b('#gcfx-tip'), e) || x(b('#gcfx-btn'), e))]; });
      ok(!hit[0] && !hit[1], 'TV lobby: the sound tip covers neither the QR code nor anything else');
    }
    const fakeLock = [() => { window.__wl = 0; Object.defineProperty(navigator, 'wakeLock', { value: { request: () => { window.__wl++; return Promise.resolve({ addEventListener() {} }); } } }); }];
    const ana = await open(320, 568, `/join/${code}/`, fakeLock), ben = await call('POST', `/rooms/${code}/join`, { name: 'Ben' });
    await ana.fill('#jn', 'Ana'); await ana.click('#joinf .btn.go'); await ana.waitForSelector('#jn', { state: 'detached' });
    ok(await ana.evaluate(() => document.documentElement.scrollWidth <= 320 && innerWidth <= 320), 'a 320 px phone fits, top bar included');
    await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H); await ana.waitForSelector('#pad');
    ok(await ana.evaluate(() => window.__wl > 0), 'a player\'s phone is kept awake during the game');
    ok(!(await ana.locator('#talkbtn').isVisible()), 'the chat button isn\'t on top of the drawing buttons');
    // One finger draws, and a second one lands on the pad.
    await ana.evaluate(() => { const c = document.getElementById('pad'), b = c.getBoundingClientRect(); c.setPointerCapture = () => {}; const f = (t, id, x, y) => c.dispatchEvent(new PointerEvent(t, { pointerId: id, clientX: b.left + x, clientY: b.top + y, bubbles: true, cancelable: true }));
      f('pointerdown', 1, 20, 20); f('pointermove', 1, 60, 20); f('pointerdown', 2, 200, 150); f('pointermove', 2, 180, 120); f('pointermove', 1, 100, 20); f('pointerup', 2, 180, 120); f('pointermove', 1, 140, 20); f('pointerup', 1, 140, 20); });
    const kept = () => ana.evaluate(() => JSON.parse(sessionStorage.getItem('gc_pad')).s);
    let k = await kept(); ok(k.length === 1 && k[0].a.filter((v, i) => i % 2).every((y) => y === k[0].a[1]) && k[0].a.length >= 8, 'a resting palm doesn\'t scribble over a drawing');
    await ana.reload(); await ana.waitForSelector('#pad'); await ana.click('[data-act=drawdone]');
    await ana.waitForFunction(() => GCHooks.S.st.me && GCHooks.S.st.me.done, null, { timeout: 8000 }).then(() => ok(true, 'a refresh keeps the drawing'), () => ok(false, 'a refresh keeps the drawing'));
    await ana.context().setOffline(true); const msg = await ana.evaluate(() => GCHooks.hostDo('next').then(() => document.getElementById('toast').textContent)); ok(/No connection/.test(msg), 'no signal: a plain message, not "Failed to fetch"'); await ana.context().setOffline(false);
    await ana.evaluate(() => { setTimeout(() => { throw new Error('robust test "Secret Name"'); }); }); await tv.waitForTimeout(4200);
    const s = await http('GET', 'gctest/v1/stats?code=' + code);
    ok(+s.room.tv === 1, 'stats: a TV showed this room'); const e = s.errors.find((x) => /robust test/.test(x.msg)); ok(e && !/Secret/.test(e.msg) && e.game === 'scribble' && e.screen === 'play', 'stats: script errors are noted, without what people typed');
    await browser.close();
  },
};
const pick = process.argv[3] ? process.argv[3].split(',') : Object.keys(jobs);
await Promise.all(pick.map((k) => jobs[k]().catch((e) => ok(false, k + ' crashed: ' + e.stack.split('\n').slice(0, 3).join(' ')))));
console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
