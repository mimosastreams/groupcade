// Trivia setup page: specialty categories start off for every new room, even if an older visit saved them on.
//   node plugin/tests/specialty-cats.mjs plugin/groupcade [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const P = process.argv[2] || 'plugin/groupcade', OUT = process.argv[3], rd = (f) => fs.readFileSync(path.join(P, f), 'utf8');
if (OUT) fs.mkdirSync(OUT, { recursive: true });
const cats = ['Movies', 'Music', 'Sports'], specCats = ['Christmas Movies', 'Video Games'];
const cfg = { api: 'http://gc.test/wp-json/groupcade/v1', game: 'trivia', gameName: 'Trivia', party: 'http://gc.test/trivia/', site: 'http://gc.test/', tvLink: 'http://gc.test/tv/', code: '', ver: 'x', tv: false, stream: false, cast: false, castApp: '', maxPlayers: 50, pickLink: '', cats, specCats, rounds: [10, 15, 20, 0], secs: [15, 20, 30, 45, 60] };
const html = rd('games/trivia/assets/app.html').split('{{QRLIB}}').join(rd('assets/qrcode.js')).split('{{CONFIG}}').join(JSON.stringify(cfg)).split('{{LOGO}}').join(rd('assets/groupcade-logo.svg')).replace(/\{\{(LOGOTV|MASCOT)\}\}/g, '');
let bad = 0; const ok = (n, v) => { console.log((v ? 'ok   ' : 'FAIL ') + n); if (!v) bad++; };
const browser = await pw.chromium.launch();
async function open(saved) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 }), p = await ctx.newPage();
  const t = { p, made: null, errs: [] }; p.on('pageerror', (e) => t.errs.push(e.message));
  if (saved) await p.addInitScript((v) => { if (!localStorage.getItem('gc_cats')) localStorage.setItem('gc_cats', v); }, JSON.stringify(saved));
  await p.route('**/*', (r) => {
    const u = r.request().url();
    if (u.endsWith('/rooms') && r.request().method() === 'POST') { t.made = r.request().postDataJSON(); return r.fulfill({ status: 400, json: { message: 'stop here' } }); }
    if (u.includes('wp-json')) return r.fulfill({ json: {} });
    return u.startsWith('http://gc.test') ? r.fulfill({ contentType: 'text/html', body: html }) : r.abort();
  });
  t.load = async () => { await p.goto('http://gc.test/trivia/'); await p.waitForSelector('[data-hcat]', { state: 'attached' }); };
  t.on = () => p.$$eval('[data-hcat].on', (b) => b.map((x) => x.getAttribute('data-hcat')).join());
  t.tap = (sel) => p.$eval(sel, (b) => b.click());
  await t.load(); return t;
}
let t = await open(null);
ok('first visit: regular on, specialty off', (await t.on()) === cats.join());
ok('Video Games sits in the specialty row', !!(await t.p.$('[data-hcat="Video Games"][data-spec]')));
if (OUT) { const e = await t.p.$('[data-hcat="Video Games"]'); await e.scrollIntoViewIfNeeded(); await t.p.screenshot({ path: path.join(OUT, 'specialty.png') }); }
await t.tap('[data-hcats=none]'); await t.tap('[data-hcats=all]');
ok('"All" leaves specialty off', (await t.on()) === cats.join());
await t.tap('[data-hcat="Video Games"]'); await t.tap('[data-mode=points]');
ok('turned on, it survives changing the mode', (await t.on()) === cats.join() + ',Video Games');
await t.tap('[data-act=create]'); await t.p.waitForTimeout(200);
ok('the room is made with it', t.made && t.made.cats.join() === cats.join() + ',Video Games');
await t.load();
ok('next visit: off again', (await t.on()) === cats.join());
await t.tap('[data-hcats=none]'); await t.tap('[data-hcat="Video Games"]'); await t.tap('[data-mode=survive]');
ok('specialty alone works', (await t.on()) === 'Video Games');
await t.load();
ok('after specialty alone, the next visit has every regular category', (await t.on()) === cats.join());
ok('no page errors', !t.errs.length);
t = await open(['Movies', 'Video Games', 'Christmas Movies']);
ok('older saved picks: Movies stays, specialty is off', (await t.on()) === 'Movies');
await browser.close(); process.exit(bad ? 1 : 0);
