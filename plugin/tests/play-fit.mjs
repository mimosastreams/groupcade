// Scribble Squad and Phony Baloney on a player's phone: everything needed to draw, guess or write is on screen
// at once, with the browser's bars showing and with the keyboard open.
//   node plugin/tests/play-fit.mjs plugin/groupcade [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const P = process.argv[2] || 'plugin/groupcade', OUT = process.argv[3], rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (n, v) => { console.log((v ? 'ok   ' : 'FAIL ') + n); if (!v) bad++; };
// Width, height with the browser's bars, height with the keyboard open too.
const sizes = { 'small-android': [360, 560, 300], 'iphone-se': [375, 548, 290], iphone: [390, 664, 370], 'iphone-max': [430, 740, 420] };
const sketch = [{ c: '#FF6B4A', w: 20, a: [100, 100, 900, 700] }];
const screens = {
  draw: ['scribble', { phase: 'draw', me: { id: 1, name: 'A', score: 0, word: 'a carrot running from a rabbit' } }, ['#pad', '[data-col]', '[data-wid]', '[data-act=undo]', '[data-act=clear]', '[data-act=drawdone]']],
  guess: ['scribble', { phase: 'show', cur: { k: 1, n: 3, mask: '______ ____ __ ______', artist: 'Bob', sketch, got: [] }, feed: [], me: { id: 1, name: 'A', score: 0 } }, ['#gq', '#guessf button', '[data-sk=cur]'], '#gq'],
  write: ['baloney', { phase: 'write', p: { cat: 'law', catN: 'Strange Law', title: 'Japan', q: 'Until 2015, an old law let police raid nightclubs for letting customers ____ after midnight.' }, me: { id: 1, name: 'A', score: 0, gain: 0, fake: '', vote: 0, lol: -1, own: [] } }, ['#fk', '#fakef button'], '#fk'],
};
const browser = await pw.chromium.launch();
await Promise.all(Object.entries(screens).flatMap(([scr, [game, state, need, box]]) => [false, true].map(async (host) => {
  const colors = [...new Set(rd('games/scribble/class-gc-scribble.php').match(/const COLORS\s*=.*/)[0].match(/#\w{6}/g))];
  const cfg = { colors, api: 'http://gc.test/wp-json/groupcade/v1', game, gameName: game, party: `http://gc.test/${game}/`, site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: 'NCWDKD', ver: 'x', tv: false, stream: false, cast: false, castApp: '', maxPlayers: 50, pickLink: '' };
  const html = rd(`games/${game}/assets/app.html`).split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg)).split('{{LOGO}}').join(rd('assets/groupcade-logo.svg')).replace(/\{\{(LOGOTV|MASCOT)\}\}/g, '');
  for (const [size, [w, h, kb]] of Object.entries(sizes)) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: true, hasTouch: true }), p = await ctx.newPage(), errs = [], t = Date.now(), name = `${scr} ${size}${host ? ' host playing' : ''}`;
    p.on('pageerror', (e) => errs.push(e.message));
    await p.addInitScript((host) => { localStorage.setItem('gc_tok_NCWDKD', 't'); if (host) localStorage.setItem('gc_host_NCWDKD', 'h'); }, host);
    await p.route('**/*', (r) => {
      const u = r.request().url();
      if (u.includes('/rooms')) return r.fulfill({ json: { code: 'NCWDKD', game, round: 1, rounds: 3, secs: 60, players: ['A', 'Bob', 'Cy'].map((n, i) => ({ id: i + 1, name: n, score: 0, alive: true })), winners: [], now: Date.now(), t0: t - 1000, t1: t + 59000, h: 'a', ver: 1, chat: [], max: 50, alive: 3, drawers: 3, locked: 0, ...state } });
      if (u.includes('wp-json')) return r.fulfill({ json: {} });
      return u.startsWith('http://gc.test') ? r.fulfill({ contentType: 'text/html', body: html }) : r.abort();
    });
    await p.goto(`http://gc.test/${game}/NCWDKD?play=1`); await p.waitForSelector(need[0], { timeout: 8000 }).catch(() => {}); await p.waitForTimeout(250);
    if (scr === 'draw') ok(`${name}: all ${colors.length} colors show`, colors.length > 1 && await p.locator('[data-col]').count() === colors.length);
    const look = (need) => p.evaluate((need) => {
      const miss = [], st = document.querySelector('.hoststrip'), end = innerHeight - (st ? st.offsetHeight : 0);
      need.forEach((s) => { const els = [...document.querySelectorAll(s)]; if (!els.length) miss.push(s + ' is missing');
        els.forEach((e) => { const r = e.getBoundingClientRect(), on = document.elementFromPoint(r.left + r.width / 2, Math.min(r.top + r.height / 2, innerHeight - 1)); if (r.top < 0 || r.bottom > end + 1 || r.right > innerWidth + 1) miss.push(`${s} ends at ${Math.round(r.bottom)} of ${end}`); else if (on !== e && !e.contains(on)) miss.push(s + ' is covered'); }); });
      const c = document.querySelector('#pad,[data-sk=cur]'); return { miss, w: c ? Math.round(c.getBoundingClientRect().width) : 0 };
    }, need);
    let m = await look(need); ok(`${name}: all on screen${m.w ? `, picture ${m.w}px wide` : ''} ${m.miss.join('; ')}`, !m.miss.length && (!m.w || m.w >= 220));
    if (OUT) await p.screenshot({ path: path.join(OUT, `${scr}-${size}${host ? '-host' : ''}.png`) });
    if (box && !host) {
      await p.focus(box); await p.setViewportSize({ width: w, height: kb }); await p.waitForTimeout(200);
      m = await look(need.filter((s) => s !== '#fakef button')); // The keyboard's own Send key locks it in.
      ok(`${name}, keyboard open: ${m.w ? `picture ${m.w}px wide` : 'box on screen'} ${m.miss.join('; ')}`, !m.miss.length && (!m.w || m.w >= 160));
      if (OUT) await p.screenshot({ path: path.join(OUT, `${scr}-${size}-keyboard.png`) });
      await p.evaluate(() => document.activeElement.blur()); await p.setViewportSize({ width: w, height: h }); await p.waitForTimeout(200);
      m = await look(need); ok(`${name}: back to normal after typing ${m.miss.join('; ')}`, !m.miss.length && !await p.evaluate(() => document.body.classList.contains('kb')));
    }
    ok(`${name}: no page errors ${errs.join('; ')}`, !errs.length); await ctx.close();
  }
})));
await browser.close(); console.log(bad ? `${bad} failed` : 'all good'); process.exit(bad ? 1 : 0);
