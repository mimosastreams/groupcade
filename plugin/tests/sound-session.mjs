// Sound on the TV screen: asks iOS for "playback" audio (so Silent Mode can't mute an AirPlay TV) before the
// first sound, lets go when muted, restarts sound that iOS paused, and leaves other screens alone.
//   node plugin/tests/sound-session.mjs plugin/groupcade
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const P = process.argv[2] || 'plugin/groupcade', rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
const sfx = rd('assets/sfx.html').replace('{{SFXENGINE}}', () => rd('assets/sfx-engine.js'));
let bad = 0; const ok = (n, v) => { console.log((v ? 'ok   ' : 'FAIL ') + n); if (!v) bad++; };
function page(game, tv) {
  const t = rd(`games/${game}/assets/app.html`), at = t.lastIndexOf('</body>');
  const cfg = { api: 'http://gc.test/wp-json/groupcade/v1', game, gameName: game, party: `http://gc.test/${game}/`, site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: tv ? 'NCWDKD' : '', ver: 'x', tv, stream: false, cast: false, castApp: '', maxPlayers: 50, pickLink: '' };
  return (t.slice(0, at) + sfx + t.slice(at)).split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg)).replace(/\{\{(LOGO|LOGOTV|MASCOT)\}\}/g, '');
}
const browser = await pw.chromium.launch({ args: ['--autoplay-policy=no-user-gesture-required'] }); // Like the app's TV web view.
for (const game of ['trivia', 'baloney', 'scribble']) for (const tv of [true, false]) {
  const p = await browser.newPage(), errs = [];
  p.on('pageerror', (e) => errs.push(e.message));
  await p.addInitScript(() => {
    window.__log = []; let type = 'auto';
    Object.defineProperty(navigator, 'audioSession', { configurable: true, value: { get type() { return type; }, set type(v) { type = v; window.__log.push(v); } } });
    const AC = window.AudioContext; window.AudioContext = class extends AC { constructor() { super(); window.__ac = this; window.__log.push('ctx'); } };
  });
  await p.route('**/*', (r) => r.request().url().includes('/wp-json/')
    ? r.fulfill({ json: { code: 'NCWDKD', game, phase: 'lobby', round: 0, rounds: 5, players: [], winners: [], now: Date.now(), h: 'x', chat: [], max: 50, mode: 'points', secs: 60, alive: 0, locked: 0 } })
    : r.fulfill({ contentType: 'text/html', body: page(game, tv) }));
  await p.goto('http://gc.test/'); await p.waitForTimeout(1500);
  const get = () => p.evaluate(() => ({ log: window.__log, type: navigator.audioSession.type, ac: window.__ac ? window.__ac.state : '' }));
  let s = await get();
  if (!tv) ok(`${game} phone: stays on auto`, s.type === 'auto' && !s.log.includes('playback'));
  else {
    ok(`${game} TV: playback mode, set before audio starts`, s.type === 'playback' && s.log.indexOf('playback') < s.log.indexOf('ctx'));
    ok(`${game} TV: sound is running with no tap`, s.ac === 'running');
    await p.evaluate(() => window.__ac.suspend()); await p.waitForTimeout(1600);
    ok(`${game} TV: paused sound comes back by itself`, (await get()).ac === 'running');
    await p.keyboard.press('m'); ok(`${game} TV: muted lets go`, (await get()).type === 'auto');
    await p.keyboard.press('m'); ok(`${game} TV: unmuted takes it back`, (await get()).type === 'playback');
  }
  ok(`${game} ${tv ? 'TV' : 'phone'}: no page errors ${errs.join('; ')}`, !errs.length);
  await p.close();
}
await browser.close(); process.exit(bad ? 1 : 0);
