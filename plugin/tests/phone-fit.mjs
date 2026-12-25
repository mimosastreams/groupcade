// Trivia on a player's phone: the question and all four answers must be on screen at once, with no scrolling,
// in a phone browser with its bars showing. Also checks that a swipe locks in and the header comes back after.
//   node plugin/tests/phone-fit.mjs plugin/groupcade [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const P = process.argv[2] || 'plugin/groupcade', OUT = process.argv[3], rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
if (OUT) fs.mkdirSync(OUT, { recursive: true });
const sizes = { 'small-android': [360, 560], 'iphone-se': [375, 548], iphone: [390, 664], 'iphone-max': [430, 740], sideways: [740, 330] };
const bank = rd('games/trivia/data/questions.txt').split('\n').filter((l) => l.trim() && l[0] !== '#').map((l) => l.split('|').map((x) => x.trim()));
const longest = bank.filter((f) => f.length >= 6).sort((a, b) => b.join('').length - a.join('').length)[0];
const Q = {
  short: ['What is the largest planet in our solar system?', ['Jupiter', 'Saturn', 'Mars', 'Venus']],
  long: ['Which planet in our solar system has the most moons confirmed by astronomers as of 2023, beating out its larger neighbor for the title of moon king?', ['Jupiter, the gas giant with the big red spot', 'Saturn, the ringed planet everyone draws', 'Uranus, the ice giant tipped on its side', 'Neptune, the windy one at the far edge']],
};
if (longest) Q.bank = [longest.slice().sort((a, b) => b.length - a.length)[0], longest.slice(-4)];
const cfg = { api: 'http://gc.test/wp-json/groupcade/v1', game: 'trivia', gameName: 'Trivia', party: 'http://gc.test/trivia/', site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: 'NCWDKD', ver: 'x', tv: false, stream: false, cast: false, castApp: '', maxPlayers: 50, pickLink: '' };
const html = rd('games/trivia/assets/app.html').split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg)).split('{{LOGO}}').join(rd('assets/groupcade-logo.svg')).replace(/\{\{(LOGOTV|MASCOT)\}\}/g, '');
let bad = 0; const ok = (n, v) => { console.log((v ? 'ok   ' : 'FAIL ') + n); if (!v) bad++; };
const browser = await pw.chromium.launch();
async function run(size, ql, host) {
  const [w, h] = sizes[size], [q, choices] = Q[ql], name = `${size} ${ql}${host ? ' host playing' : ''}`;
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: true, hasTouch: true });
  const p = await ctx.newPage(), errs = []; p.on('pageerror', (e) => errs.push(e.message));
  let phase = 'q', sent = null; const now = Date.now();
  await p.addInitScript((host) => { localStorage.setItem('gc_tok_NCWDKD', 't'); if (host) localStorage.setItem('gc_host_NCWDKD', 'h'); }, host);
  await p.route('**/*', (r) => {
    const u = r.request().url();
    if (u.includes('/action')) { sent = r.request().postDataJSON(); return r.fulfill({ json: { ok: true } }); }
    if (u.includes('/rooms')) return r.fulfill({ json: { code: 'NCWDKD', game: 'trivia', phase, round: 3, rounds: 10, secs: 30, cat: 'Science & Nature', q, choices, players: ['A', 'Bob', 'Cy'].map((n, i) => ({ id: i + 1, name: n, score: 900 * i, alive: true })), winners: [], now: Date.now(), t0: phase === 'q' ? now - 1000 : now - 60000, t1: now + 30000, h: phase, ver: phase === 'q' ? 1 : 2, chat: [], max: 50, alive: 3, locked: 1, mode: 'points', last: phase === 'rev' ? { round: 3, right: 1, counts: [1, 1, 1, 0], nright: 1, left: 3 } : null, me: { id: 1, name: 'A', score: 900, alive: true, ans: sent ? 2 : 0 } } });
    if (u.includes('wp-json')) return r.fulfill({ json: {} });
    return u.startsWith('http://gc.test') ? r.fulfill({ contentType: 'text/html', body: html }) : r.abort();
  });
  await p.goto('http://gc.test/trivia/NCWDKD?play=1'); await p.waitForSelector('button.ans'); await p.waitForTimeout(400);
  const m = await p.evaluate(() => {
    const st = document.querySelector('.hoststrip'), end = innerHeight - (st ? st.offsetHeight : 0), as = [...document.querySelectorAll('button.ans')];
    const hit = as.every((a) => { const r = a.getBoundingClientRect(); return [0.1, 0.5, 0.95].every((f) => { const e = document.elementFromPoint(r.left + r.width * f, r.top + r.height / 2); return e && e.closest('button.ans') === a; }); });
    return { fits: as.length === 4 && as.every((a) => a.getBoundingClientRect().bottom <= end), hit, wide: document.documentElement.scrollWidth <= innerWidth, w: innerWidth, font: getComputedStyle(as[0]).fontSize, minH: Math.round(Math.min(...as.map((a) => a.offsetHeight))) };
  });
  ok(`${name}: all 4 answers on screen (text ${m.font}, at least ${m.minH}px tall)`, m.fits && m.wide);
  ok(`${name}: nothing covers an answer`, m.hit);
  if (OUT) await p.screenshot({ path: path.join(OUT, `${size}-${ql}${host ? '-host' : ''}.png`) });
  const bx = await p.locator('button.ans').nth(1).boundingBox(), cdp = await ctx.newCDPSession(p), y = bx.y + bx.height / 2;
  const touch = (type, x) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: x === undefined ? [] : [{ x, y }] });
  await touch('touchStart', bx.x + 20); for (let i = 1; i <= 8; i++) await touch('touchMove', bx.x + 20 + bx.width * 0.07 * i); await touch('touchEnd');
  await p.waitForTimeout(300); ok(`${name}: a swipe locks in B`, !!sent && JSON.stringify(sent).includes('2'));
  phase = 'rev'; await p.waitForFunction(() => !document.body.classList.contains('qfit'), null, { timeout: 8000 }).catch(() => {});
  ok(`${name}: header is back for the answer`, await p.locator('.top').isVisible());
  ok(`${name}: no page errors ${errs.join('; ')}`, !errs.length);
  await ctx.close();
}
const jobs = []; for (const s of Object.keys(sizes)) for (const q of Object.keys(Q)) for (const h of [false, true]) jobs.push([s, q, h]);
await Promise.all([0, 1, 2, 3].map(async () => { while (jobs.length) await run(...jobs.shift()); }));
await browser.close(); console.log(bad ? `${bad} problems` : 'all ok'); process.exit(bad ? 1 : 0);
