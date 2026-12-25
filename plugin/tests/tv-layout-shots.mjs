// TV / OBS overlay layout check: renders each game's lobby and end screen with a fake room at many
// screen sizes, flags anything cut off, under the join corner, or a wrapped join link, and saves screenshots.
//   node plugin/tests/tv-layout-shots.mjs plugin/groupcade /tmp/shots
// PHASES=best with GAMES=scribble shows Best in show voting (N sketches).
// PHASES=srev with GAMES=scribble shows the answer nobody guessed.
// PHASES=q,rev with GAMES=trivia shows a question (QLEN=long|short).
// LONGNAMES=1 uses 16-character names (the join limit).
// Env: TMODE=survival (trivia last-one-standing), GAMES=scribble,trivia,baloney SIZES=1920x1080,1280x720 PHASES=end,lobby N=5 (players) LOOK=clear
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const { chromium } = pw;
const P = process.argv[2], OUT = process.argv[3]; fs.mkdirSync(OUT, { recursive: true });
const rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
function page(game, stream){
  let t = rd(`games/${game}/assets/app.html`);
  const sfx = rd('assets/sfx.html').replace('{{SFXENGINE}}', rd('assets/sfx-engine.js'));
  const scfg = { overlay: stream, key: '', api: 'http://gc.test/wp-json/groupcade/v1', join: 'https://groupcade.com/join/', stream: 'https://groupcade.com/stream/', account: '/account/', maxStream: 200 };
  const snip = rd('assets/stream.html').replace('{{STREAMCFG}}', JSON.stringify(scfg));
  const obs = stream ? '<style>body { background-color: rgba(0, 0, 0, 0); margin: 0px auto; overflow: hidden; }</style>' : ''; // OBS Browser Source default custom CSS
  const at = t.lastIndexOf('</body>'); t = t.slice(0, at) + sfx + '\n' + snip + '\n' + obs + t.slice(at);
  const cfg = { api: 'http://gc.test/wp-json/groupcade/v1', game, gameName: game, party: 'https://groupcade.com/' + game + '/', site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: 'NCWDKD', ver: 'x', tv: true, stream, cast: false, castApp: '', maxPlayers: 50, pickLink: '' };
  const art = (f) => { try { return rd('assets/brand/' + f); } catch(e){ return ''; } };
  return t.split('{{LOGO}}').join(rd('assets/groupcade-logo.svg')).split('{{LOGOTV}}').join(art('groupcade-horizontal-dark.svg')).split('{{MASCOT}}').join(art('groupcade-tv.svg')).split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg));
}
const names = process.env.LONGNAMES ? ['MasterChiefWWWWW', 'ArelySkywalker42', 'xXSniperWolfXx99', 'BigDaveTheGreatt', 'StephanieLongnam', 'Zed', 'Q'] : process.env.TMODE ? ['ArelySkywalker', 'Easy Target', 'tdeviance', 'Mimosa', 'My mom', 'Zed', 'Q'] : ['your mom', 'ArelySkywalker', 'Mimosa', 'Big Dave', 'Stephanie Longname', 'Zed', 'Q'];
function sketch(){ // a little horse with a party hat
  const pts = []; for (let i = 0; i <= 40; i++) { const a = i / 40 * Math.PI * 2; pts.push(Math.round(450 + 170 * Math.cos(a)), Math.round(380 + 60 * Math.sin(a))); }
  return [{ c: '#1B1F3B', w: 6, p: pts.join(',') }, { c: '#1B1F3B', w: 6, p: '330,420,320,560' }, { c: '#1B1F3B', w: 6, p: '400,430,395,580' }, { c: '#1B1F3B', w: 6, p: '520,430,525,580' }, { c: '#1B1F3B', w: 6, p: '590,420,600,560' }, { c: '#1B1F3B', w: 6, p: '610,350,700,250' }, { c: '#FF6B4A', w: 8, p: '700,250,720,130,740,250' }];
}
function state(game, n, lb, phase){
  const players = names.slice(0, n).map((name, i) => ({ id: i + 1, name, score: [9420, 8810, 8640, 6200, 4100, 900, 0][i], a: i === 2 }));
  const st = { code: 'NCWDKD', game, phase: 'end', round: 3, rounds: 3, players, winners: [names[0]], now: Date.now(), h: 'x', chat: [], max: 200, stream: { on: true, look: process.env.LOOK || 'full', safe: true, lb: 'stream' }, mode: 'points', secs: 60, alive: n, locked: n };
  if (process.env.TMODE && game === 'trivia') { st.mode = process.env.TMODE; st.round = 9; st.winners = [players[0].name]; players.forEach((p, i) => { p.alive = i === 0; p.ko = i ? 10 - i : 0; p.best = 9 - i; }); }
  if (game === 'scribble') { st.gallery = [{ artist: names[0], v: 2, sketch: sketch() }]; st.awards = [{ k: 'eye', name: names[1], n: 10 }]; }
  if (game === 'baloney') { st.awards = [{ k: 'fool', name: names[2], n: 6 }, { k: 'truth', name: names[0], n: 4 }]; }
  if (phase === 'lobby') { st.phase = 'lobby'; st.players = [{ id: 1, name: 'ArelySkywalker', score: 0 }]; st.winners = []; st.max = 50; st.stream.on = false; }
  if (phase === 'q' || phase === 'rev') { // a trivia question on screen: QLEN=long|short (Dylan 2026-12-19: 3-line questions pushed "Fastest right answer" off the OBS screen)
    const long = (process.env.QLEN || 'long') === 'long';
    Object.assign(st, { phase, round: 4, rounds: 10, cat: 'Science & Nature', t0: Date.now() + (phase === 'q' ? -3000 : -60000), t1: Date.now() + 20000,
      q: long ? 'Which planet in our solar system has the most moons confirmed by astronomers as of 2023, beating out its larger neighbor for the title of moon king?' : 'What is the largest planet in our solar system?',
      choices: long ? ['Jupiter, the gas giant', 'Saturn, the ringed planet', 'Uranus, the ice giant', 'Neptune, the windy one'] : ['Jupiter', 'Saturn', 'Mars', 'Venus'],
      locked: 2, alive: n });
    players.forEach((p, i) => { p.alive = true; p.in = i < 2; });
    if (phase === 'rev') st.last = { round: 4, right: 1, counts: [2, 2, 1, 0], nright: 2, left: n, fast: { name: 'Stephanie Longname', ms: 3400 }, out: [], outN: 0 };
  }
  if (phase === 'best' && game === 'scribble') { // Best in show voting: one sketch per player (Dylan 2026-12-19: cut off in OBS)
    const words = ['party hat', 'sleepy cat', 'volcano', 'pizza', 'robot', 'banana', 'ghost'];
    Object.assign(st, { phase: 'best', round: 3, t0: Date.now() - 3000, t1: Date.now() + 30000, locked: 1, alive: n,
      gallery: players.map((p, i) => ({ artist: p.name, word: words[i], sketch: sketch() })) });
  }
  if (phase === 'srev' && game === 'scribble') { // The answer after a sketch nobody guessed: the artist loses points.
    Object.assign(st, { phase: 'srev', round: 1, t0: Date.now(), t1: Date.now() + 30000, alive: n, feed: [],
      cur: { k: 0, n: 5, artist: names[0], sketch: sketch(), mask: '____', word: 'a horse in high heels', got: [], lost: 200 } });
  }
  if (lb && phase !== 'lobby') st.lb = { period: 'stream', top: players.slice(0, 5).map((p, i) => ({ name: p.name, wins: 5 - i, games: 7 })) };
  return st;
}
const browser = await chromium.launch();
const sizes = (process.env.SIZES || '1920x1080,1280x720,1686x948,1440x900,1024x768,2560x1080').split(',');
const games = (process.env.GAMES || 'scribble,trivia,baloney').split(',');
const report = [];
const phases = (process.env.PHASES || 'end,lobby').split(',');
for (const phase of phases) for (const game of games) for (const mode of ['stream', 'tv']) for (const lb of (mode === 'stream' && phase === 'end' ? [false, true] : [false])) for (const sz of sizes) {
  const [w, h] = sz.split('x').map(Number);
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
  const pg = await ctx.newPage();
  const html = page(game, mode === 'stream');
  await pg.route('**/*', (r) => {
    const u = r.request().url();
    if (u.startsWith('http://gc.test/wp-json/')) return r.fulfill({ contentType: 'application/json', body: JSON.stringify(state(game, +(process.env.N || 5), lb, phase)) });
    if (u.startsWith('http://gc.test/')) return r.fulfill({ contentType: 'text/html', body: html });
    return r.continue();
  });
  await pg.goto('http://gc.test/tv/NCWDKD/');
  await pg.waitForTimeout(1500);
  // Overlap/overflow checks: things cut off by the window, or covered by the join corner.
  const issues = await pg.evaluate(() => {
    const out = [], vw = innerWidth, vh = innerHeight;
    const vis = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; };
    const corner = document.getElementById('gcs-corner'), lbx = document.getElementById('gcs-lb');
    const cr = corner && getComputedStyle(corner).display !== 'none' ? corner.getBoundingClientRect() : null;
    const lr = lbx && getComputedStyle(lbx).display !== 'none' ? lbx.getBoundingClientRect() : null;
    const hit = (a, b) => b && a.left < b.right - 1 && a.right > b.left + 1 && a.top < b.bottom - 1 && a.bottom > b.top + 1;
    document.querySelectorAll('.tvwin .lab, .tvwin .win, .tvwin .disc, .tvwin .sub, .tvwin h2, .tvwin .stand li, .tvwin .sticker, .tvwin .tvbest, .tvwin .tvwait').forEach((e) => {
      if (!vis(e)) return; const r = e.getBoundingClientRect(), n = (e.className || e.tagName) + ':' + e.textContent.trim().slice(0, 18);
      if (r.left < -1 || r.top < -1 || r.right > vw + 1 || r.bottom > vh + 1) out.push('offscreen ' + n);
      if (hit(r, cr)) out.push('under QR ' + n); if (hit(r, lr)) out.push('under LB ' + n);
      if (e.scrollWidth > e.clientWidth + 2 && getComputedStyle(e).overflow !== 'visible') out.push('clipped ' + n);
    });
    document.querySelectorAll('.tvwin .stand .s').forEach((e) => { const li = e.closest('li').getBoundingClientRect(), r = e.getBoundingClientRect(); if (r.right > li.right + 1) out.push('score spills ' + e.textContent); });
    if (cr && lr && hit(cr, lr)) out.push('QR over LB');
    document.querySelectorAll('.tvl .url, .tvl .count, .tvl h1, .tvl .tiles span, .tvl .pcard, .tvl .tvfoot, .tvl .qrrow').forEach((e) => {
      if (!vis(e)) return; const r = e.getBoundingClientRect(), n = (e.className || e.tagName) + ':' + e.textContent.trim().slice(0, 18);
      if (r.left < -1 || r.top < -1 || r.right > vw + 1 || r.bottom > vh + 1) out.push('offscreen ' + n);
    });
    const u = document.querySelector('.tvl .url'); if (u) { const lh = parseFloat(getComputedStyle(u).lineHeight) || parseFloat(getComputedStyle(u).fontSize) * 1.05; if (u.getBoundingClientRect().height > lh * 1.5) out.push('url wraps'); }
    document.querySelectorAll('.tvq h1, .tva, .tvfoot2, .verdictbig, .tvfoot2 .prog').forEach((e) => {
      if (!vis(e)) return; const r = e.getBoundingClientRect(), n = (e.className || e.tagName) + ':' + e.textContent.trim().slice(0, 18);
      const still = document.querySelector('.still'); const sb = still && vis(still) ? still.getBoundingClientRect().top : vh;
      if (r.left < -1 || r.top < -1 || r.right > vw + 1 || r.bottom > Math.min(vh, sb) + 1) out.push('offscreen ' + n);
    });
    document.querySelectorAll('.tvgal .gitem, .tvh').forEach((e) => {
      if (!vis(e)) return; const r = e.getBoundingClientRect(), n = (e.className || e.tagName) + ':' + e.textContent.trim().slice(0, 18);
      const still = document.querySelector('.still'); const sb = still && vis(still) ? still.getBoundingClientRect().top : vh;
      if (r.left < -1 || r.top < -1 || r.right > vw + 1 || r.bottom > Math.min(vh, sb) + 1) out.push('offscreen ' + n);
    });
    const bg = getComputedStyle(document.body).backgroundColor; if (document.body.classList.contains('stream') && !document.body.classList.contains('clear') && /rgba\(0, 0, 0, 0\)|transparent/.test(bg)) out.push('body bg transparent in Full scene');
    return out;
  });
  const f = `${phase}-${game}-${mode}${lb ? '-lb' : ''}-${sz}.png`;
  await pg.screenshot({ path: path.join(OUT, f) });
  report.push(f + ': ' + (issues.length ? issues.join(' | ') : 'OK'));
  await ctx.close();
}
console.log(report.join('\n'));
await browser.close();
