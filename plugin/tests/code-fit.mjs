// The host's lobby on a phone: every room code, even the widest letters, must stay inside its card,
// with the real font and with the wider one shown while it loads.
//   node plugin/tests/code-fit.mjs plugin/groupcade [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync, execFileSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const P = process.argv[2] || 'plugin/groupcade', OUT = process.argv[3], rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (n, v) => { console.log((v ? 'ok   ' : 'FAIL ') + n); if (!v) bad++; };
const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36', got = {};
const font = (u) => { if (!(u in got)) { try { got[u] = execFileSync('curl', ['-fsS', '-m', '15', '-A', UA, u]); } catch (e) { got[u] = null; } } return got[u]; };
const browser = await pw.chromium.launch();
await Promise.all(['trivia', 'baloney', 'scribble', 'charades'].flatMap((g) => [[g, true], [g, false]]).map(async ([game, web]) => {
  const cfg = { api: 'http://gc.test/wp-json/groupcade/v1', game, gameName: game, party: `http://gc.test/${game}/`, site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: 'NWWCT2', ver: 'x', tv: false, stream: false, cast: false, castApp: '', maxPlayers: 50, pickLink: '' };
  const html = rd(`games/${game}/assets/app.html`).split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg)).split('{{LOGO}}').join(rd('assets/groupcade-logo.svg')).replace(/\{\{(LOGOTV|MASCOT)\}\}/g, '');
  const ctx = await browser.newContext({ viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true }), p = await ctx.newPage(), errs = [];
  p.on('pageerror', (e) => errs.push(e.message));
  await p.addInitScript(() => localStorage.setItem('gc_host_NWWCT2', 'h'));
  await p.route('**/*', (r) => {
    const u = r.request().url(), now = Date.now();
    if (u.includes('/rooms')) return r.fulfill({ json: { code: 'NWWCT2', game, phase: 'lobby', round: 0, rounds: 3, secs: 30, players: [], winners: [], now, t0: 0, t1: 0, h: 'a', ver: 1, chat: [], max: 50, alive: 0, mode: 'points', host: true, cats: [], shown: [], board: [] } });
    if (u.includes('wp-json')) return r.fulfill({ json: {} });
    if (web && /fonts\.g/.test(u) && font(u)) return r.fulfill({ contentType: u.includes('css2') ? 'text/css' : 'font/woff2', headers: { 'access-control-allow-origin': '*' }, body: font(u) });
    return u.startsWith('http://gc.test') ? r.fulfill({ contentType: 'text/html', body: html }) : r.abort();
  });
  await p.goto(`http://gc.test/${game}/NWWCT2`); await p.waitForSelector('.big-code', { timeout: 8000 }).catch(() => {});
  await p.evaluate(() => document.fonts.ready); const real = await p.evaluate(() => [...document.fonts].some((f) => /Baloo/.test(f.family) && f.status === 'loaded'));
  const name = `${game} ${real ? 'Baloo' : 'fallback font'}`; if (web && !real) console.log(`note ${game}: could not load the real font`);
  for (const w of [320, 360, 390, 430, 768, 1280]) {
    await p.setViewportSize({ width: w, height: 800 }); await p.waitForTimeout(80);
    const m = await p.evaluate(() => {
      const el = document.querySelector('.big-code'); if (!el) return null;
      const card = el.closest('.card') || el.parentElement, c = card.getBoundingClientRect(), pad = parseFloat(getComputedStyle(card).paddingRight), old = el.textContent, out = {};
      for (const code of ['NWWCT2', 'WWWWWW', 'MMMMMM', 'K7M4QX']) {
        el.textContent = code; dispatchEvent(new Event('resize')); const g = document.createRange(); g.selectNodeContents(el); const r = g.getBoundingClientRect(), ls = parseFloat(getComputedStyle(el).letterSpacing) || 0;
        out[code] = { spare: Math.round(Math.min(c.right - pad - (r.right - ls), r.left - c.left - pad)), w: Math.round(r.width), font: getComputedStyle(el).fontSize };
      }
      el.textContent = old; dispatchEvent(new Event('resize')); return out;
    });
    ok(`${name} ${w}px: ${m ? Object.entries(m).map(([k, v]) => `${k} ${v.spare}px spare (${v.font})`).join(', ') : 'no code shown'}`, m && Object.values(m).every((v) => v.spare >= -1));
    if (OUT && w === 390) await p.screenshot({ path: path.join(OUT, `code-${game}-${web ? 'web' : 'fallback'}.png`) });
  }
  ok(`${name}: no page errors ${errs.join('; ')}`, !errs.length);
  await ctx.close();
}));
await browser.close(); console.log(bad ? `${bad} failed` : 'all good'); process.exit(bad ? 1 : 0);
