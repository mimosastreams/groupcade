// iPhone hosts who play from Safari are told that Screen Mirroring shows their whole phone. Nobody else sees it.
//   node plugin/tests/mirror-note.mjs http://127.0.0.1:8899 [screenshot folder]
import fs from 'fs'; import path from 'path'; import { createRequire } from 'module'; import { execSync } from 'child_process';
const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3]; if (OUT) fs.mkdirSync(OUT, { recursive: true });
let bad = 0; const ok = (v, n) => { console.log((v ? '  ok   ' : '  FAIL ') + n); if (!v) bad++; };
const browser = await pw.chromium.launch(), IPHONE = pw.devices['iPhone 13'].userAgent, ANDROID = pw.devices['Pixel 5'].userAgent;
const run = async (game) => {
  const room = await (await fetch(site + '/wp-json/groupcade/v1/rooms', { method: 'POST', headers: { 'X-Groupcade': '1', 'Content-Type': 'application/json' }, body: JSON.stringify({ game }) })).json(), code = room.code;
  for (const [who, userAgent, host, app, want] of [['iphone host', IPHONE, 1, 0, true], ['iphone guest', IPHONE, 0, 0, false], ['android host', ANDROID, 1, 0, false], ['app host', IPHONE, 1, 1, false]]) {
    const ctx = await browser.newContext({ userAgent, viewport: { width: 390, height: 664 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true }), p = await ctx.newPage(), errs = []; p.on('pageerror', (e) => errs.push(e.message));
    await p.addInitScript(([c, h, a]) => { if (h) localStorage.setItem('gc_host_' + c, h); if (a) window.GROUPCADE_APP = { tv: true, os: 'ios' }; }, [code, host ? room.host : '', app]);
    await p.goto(`${site}/${game}/${code}/?play=1`); await p.waitForSelector('text=Join game'); await p.waitForTimeout(400);
    const note = p.locator('.mirrornote'), shown = await note.count() === 1; ok(shown === want, `${game}, ${who}: ${want ? 'warned' : 'no warning'}`);
    if (want && shown) {
      const t = await note.innerText(); ok(/\/tv\b/.test(t) && t.includes(code), `${game}: names the TV page and the code`);
      ok(/^https:\/\/apps\.apple\.com\//.test(await note.locator('a').getAttribute('href')), `${game}: links to the App Store`);
      ok(await p.evaluate(() => Math.max(document.documentElement.scrollWidth, innerWidth) <= screen.width), `${game}: fits the phone`);
      if (OUT) await p.screenshot({ path: path.join(OUT, game + '.png'), fullPage: true });
      await p.click('[data-act=hostscreen]'); await p.locator('[data-act=tvsheet]').first().click(); ok(await p.locator('#sheet a[href*="apps.apple.com"]').isVisible(), `${game}: Show on TV links to the app too`);
    }
    ok(!errs.length, `${game}, ${who}: no page errors ${errs.join('; ')}`); await ctx.close();
  }
};
await Promise.all(['scribble', 'charades', 'baloney', 'trivia'].map(run));
await browser.close(); console.log(bad ? `${bad} problems` : '\nall ok'); process.exit(bad ? 1 : 0);
