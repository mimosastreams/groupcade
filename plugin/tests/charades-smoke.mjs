// End-to-end smoke test of Charades against a running site.
//   node plugin/tests/charades-smoke.mjs http://127.0.0.1:8899 [shots dir]
// Plays a 1-round game with three players and one who only guesses. With a shots dir it also opens the
// real pages (TV, host, four phones), plays through them and saves screenshots.
import { createRequire } from 'module'; import { execSync } from 'child_process';
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), OUT = process.argv[3];
const base = site + '/wp-json/groupcade/v1';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;
const ok = (c, m) => { console.log((c ? '  ok   ' : '  FAIL ') + m); if (!c) failures++; };
async function call(method, path, body, headers = {}) {
  const h = { 'X-Groupcade': '1', ...headers }; if (body) h['Content-Type'] = 'application/json';
  const r = await fetch(base + path, { method, headers: h, body: body ? JSON.stringify(body) : undefined });
  return { status: r.status, j: await r.json().catch(() => ({})) };
}
async function room(settings, names) {
  const made = await call('POST', '/rooms', { game: 'charades', ...settings }), code = made.j.code, H = { 'X-Party-Host': made.j.host };
  const P = {};
  for (const n of names) P[n] = { 'X-Party-Token': (await call('POST', `/rooms/${code}/join`, { name: n })).j.token };
  const r = { code, made, P, names, H, host: (action, x = {}) => call('POST', `/rooms/${code}/host`, { action, ...x }, H), act: (n, type, x = {}) => call('POST', `/rooms/${code}/action`, { type, ...x }, P[n]), st: async (n) => (await call('GET', `/rooms/${code}`, null, n ? P[n] : {})).j };
  r.wait = async (phase, ms = 12000) => { const end = Date.now() + ms; for (;;) { const s = await r.st(); if (s.phase === phase) return s; if (Date.now() > end) throw new Error(`timed out waiting for ${phase}, at ${s.phase}`); await sleep(200); } };
  return r;
}

async function rules() {
  const g = await room({ rounds: 1, secs: 45, cats: ['animal', 'job'] }, ['Ana', 'Ben', 'Cy', 'Shy']);
  let s = await g.st();
  ok(g.made.status === 200 && s.rounds === 1 && s.secs === 45 && s.only.join() === 'animal,job' && s.actors === 4, `room ${g.code} with its settings`);
  ok((await g.host('settings', { cats: ['nope'] })).status === 400, 'at least one category stays on');
  ok((await g.act('Shy', 'role', { act: false })).status === 200 && (await g.st('Shy')).me.act === false && (await g.st()).actors === 3, 'Shy just guesses');
  await g.host('start', { now: 1 });
  const seen = new Set(), actors = [];
  for (let t = 1; t <= 3; t++) {
    s = await g.wait('ready');
    const a = s.cur.actor, others = g.names.filter((n) => n !== a), turn = s.cur.turn;
    actors.push(a);
    ok(s.cur.k === t - 1 && s.cur.n === 3 && s.t1 - s.t0 === 10000, `turn ${t} of 3: ${a} gets 10 seconds to read the prompt`);
    const pub = JSON.stringify([s, await g.st(others[0]), (await call('GET', `/rooms/${g.code}`, null, g.H)).j]);
    let mine = await g.st(a);
    ok(mine.me.actor && mine.cur.word && !pub.includes('"word"') && !pub.includes('"cat"'), `only ${a} sees the prompt (${mine.cur.word})`);
    if (t === 1) {
      const was = mine.cur.word;
      ok((await g.act(others[0], 'swap', { turn })).status === 409, 'only the actor can swap it');
      await sleep(1200); await g.act(a, 'swap', { turn }); mine = await g.st(a);
      ok(mine.cur.word !== was && mine.me.swaps === 1 && mine.t1 - mine.now > 9000, `swap gives a new prompt and a fresh 10 seconds (${mine.cur.word})`);
      await g.act(a, 'swap', { turn }); ok((await g.act(a, 'swap', { turn })).status === 409, 'two swaps, then no more');
      mine = await g.st(a);
    }
    ok(['Animals', 'Jobs'].includes(mine.cur.cat), `from a chosen category (${mine.cur.cat})`);
    ok(!seen.has(mine.cur.word), 'not a repeat'); seen.add(mine.cur.word);
    if (t === 2) await g.wait('show'); else await g.act(a, 'go', { turn });
    s = await g.st();
    ok(s.phase === 'show' && !s.cur.word && /^[^a-z]+$/i.test(s.cur.mask.replace(/_/g, '')+'-') && s.cur.cat, `clock running, everyone sees "${s.cur.mask}"`);
    const w = mine.cur.word, guess = (n, text) => g.act(n, 'guess', { turn, text });
    ok((await guess(a, w)).status === 409, 'the actor cannot guess');
    ok((await guess(others[0], 'zzz qqq')).status === 200 && (await g.st()).feed.some((f) => f.t === 'zzz qqq'), 'a wrong guess shows in the feed');
    if (t === 3) { await g.host('next'); s = await g.st(); ok(s.phase === 'srev' && !s.cur.got.length && s.players.find((p) => p.name === a).gain === 0, 'nobody got it: the actor loses nothing'); await g.host('next'); break; }
    ok((await guess(others[0], w.toUpperCase())).status === 200, `${others[0]} gets it`);
    ok((await guess(others[0], w)).status === 409, 'no second right guess');
    const me = await g.st(others[0]); ok(me.me.got > 800 && me.cur.word === w, `worth ${me.me.got}, and they see the answer`);
    for (const n of others.slice(1)) await guess(n, w);
    s = await g.wait('srev', 3000);
    ok(s.cur.word === w && s.cur.got.length === 3 && s.players.find((p) => p.name === a).gain === 600, 'everyone got it: straight to the answer, 3 × 200 for the actor');
    ok(t === 2 || s.cur.next, `next up: ${s.cur.next}`);
    await g.host('next');
  }
  ok(new Set(actors).size === 3 && !actors.includes('Shy'), `acted: ${actors.join(', ')}, never Shy`);
  s = await g.wait('end', 3000);
  ok(s.winners.length && s.awards.map((a) => a.k).join() === 'star,eye', `winner ${s.winners.join()}, awards ${s.awards.map((a) => a.name + ' ' + a.n).join(', ')}`);
  await g.host('again'); s = await g.st('Shy');
  ok(s.phase === 'lobby' && s.me.act === false && s.me.score === 0, 'play again: scores reset, Shy still just guesses');
}
async function edges() {
  const g = await room({ rounds: 2 }, ['Solo']);
  ok((await g.host('start')).status === 409 && !(await g.st()).go, 'one player: no countdown, and the host hears why');
  g.P.Two = { 'X-Party-Token': (await call('POST', `/rooms/${g.code}/join`, { name: 'Two' })).j.token };
  await g.act('Solo', 'role', { act: false }); await g.act('Two', 'role', { act: false });
  ok((await g.host('start')).j.code === 'noactor', 'nobody willing to act: no start');
  await g.act('Solo', 'role', { act: true }); await g.act('Two', 'role', { act: true });
  await g.host('start', { now: 1 });
  let s = await g.st(); const first = s.cur.actor, other = first === 'Solo' ? 'Two' : 'Solo';
  await g.host('next'); s = await g.st();
  ok(s.phase === 'ready' && s.cur.actor === other, 'the host can skip an actor');
  await call('POST', `/rooms/${g.code}/leave`, {}, g.P[other]);
  s = await g.wait('board', 12000);
  ok(s.round === 1, 'an actor who left is passed over');
  await g.host('next'); s = await g.st();
  ok(s.phase === 'ready' && s.round === 2 && s.cur.actor === first, 'round 2 starts with who is left');
  const st = await room({}, ['V1', 'V2']); await st.host('stream', { on: true });
  ok((await st.st()).actors === 0, 'streamer mode: viewers only guess unless they choose to act');
  // No repeats across rooms on the same network.
  const words = []; for (let r = 0; r < 4; r++) { const h = await room({ rounds: 5, cats: ['movie'] }, ['A', 'B']); await h.host('start', { now: 1 }); for (let i = 0; i < 6; i++) { const x = await h.st(); if (x.phase !== 'ready') { await h.host('next'); continue; } words.push((await h.st(x.cur.actor)).cur.word); await h.host('next'); } }
  ok(new Set(words).size === words.length, `${words.length} prompts over 4 rooms, no repeats`);
}
async function screens() {
  const req = createRequire(import.meta.url); let pw; try { pw = req('playwright'); } catch (e) { pw = createRequire(execSync('npm root -g').toString().trim() + '/')('playwright'); }
  const g = await room({ rounds: 1, secs: 45 }, ['Dana', 'Grandpa Joe', 'Maximiliana Rose', 'Lee']);
  const b = await pw.chromium.launch();
  const open = async (path, vp, ls) => { const c = await b.newContext({ viewport: vp }); const p = await c.newPage(); p.on('pageerror', (e) => ok(false, 'page error: ' + e.message)); await p.addInitScript((o) => { for (const k in o) localStorage.setItem(k, o[k]); }, ls); await p.goto(site + path, { waitUntil: 'commit' }); return p; };
  const pages = { tv: await open(`/tv/${g.code}/`, { width: 1280, height: 720 }, {}), host: await open(`/charades/${g.code}/`, { width: 1100, height: 760 }, { ['gc_host_' + g.code]: g.made.j.host }), home: await open('/charades/', { width: 390, height: 844 }, {}), pick: await open('/host/', { width: 1280, height: 900 }, {}) };
  for (const n of g.names) pages[n] = await open(`/charades/${g.code}/`, { width: 375, height: 667 }, { ['gc_tok_' + g.code]: g.P[n]['X-Party-Token'] });
  const shot = async (tag, who) => { await sleep(1700); for (const k of who) { await pages[k].screenshot({ path: `${OUT}/${tag}-${k.split(' ')[0]}.png` }); const over = await pages[k].evaluate(() => document.documentElement.scrollWidth - innerWidth); ok(over <= 1, `${tag} ${k}: nothing off the side (${over})`); } };
  await sleep(4000);
  await shot('1-lobby', ['tv', 'host', 'home', 'pick', 'Dana']);
  await pages.Lee.click('[data-role="0"]'); await sleep(2200); ok((await g.st('Lee')).me.act === false, 'Lee tapped I\'ll just guess');
  await pages.host.click('[data-act=start]'); await sleep(2500); await pages.host.click('[data-go=now]');
  let s = await g.wait('ready'); const a = s.cur.actor, o = g.names.filter((n) => n !== a);
  await shot('2-ready', ['tv', 'host', a, o[0]]);
  await pages[a].click('[data-act=swap]'); await sleep(1500);
  await pages[a].click('[data-act=go]'); await g.wait('show');
  const word = (await g.st(a)).cur.word;
  await sleep(1200);
  await pages[o[0]].fill('#gq', 'is it a big banana'); await pages[o[0]].click('#guessf button');
  await sleep(1500); await pages[o[0]].fill('#gq', 'half typed'); await sleep(2500);
  ok(await pages[o[0]].inputValue('#gq') === 'half typed', 'polls leave a half typed guess alone');
  await pages[o[1]].fill('#gq', word); await pages[o[1]].press('#gq', 'Enter');
  await shot('3-show', ['tv', 'host', a, o[0], o[1]]);
  await sleep(Math.max(0, 23500 - 11000)); await shot('4-hint', ['tv', o[0]]);
  ok(await pages.tv.evaluate(() => { const r = document.querySelector('#mask').getBoundingClientRect(); return r.bottom <= innerHeight && r.right <= innerWidth; }), 'the blanks fit on the TV');
  await pages.host.click('[data-act=next]'); await shot('5-answer', ['tv', 'host', a, o[0], o[1]]);
  for (let i = 0; i < 12; i++) { s = await g.st(); if (s.phase === 'end') break; await g.host('next'); }
  await shot('6-end', ['tv', 'host', o[1]]);
  await b.close();
}
await Promise.all([rules(), edges(), OUT ? screens() : null]);
console.log(failures ? `\n${failures} FAILED` : '\nall ok'); process.exit(failures ? 1 : 0);
