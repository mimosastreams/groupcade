// Streamer mode smoke test against a running site.
//   node plugin/tests/stream-smoke.mjs http://127.0.0.1:8899
// Fills a room to 50, turns streamer mode on (cap 200), checks Stream-safe starring on the
// overlay's poll, rename, and the overlay page. Needs about 55 joins from this IP.
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, '');
const base = site + '/wp-json/groupcade/v1';
let failures = 0;
const ok = (c, m) => { console.log((c ? '  ok   ' : '  FAIL ') + m); if (!c) failures++; };
async function call(method, path, body, headers = {}) {
  const h = { 'X-Groupcade': '1', ...headers };
  if (body) h['Content-Type'] = 'application/json';
  const r = await fetch(base + path, { method, headers: h, body: body ? JSON.stringify(body) : undefined });
  return { status: r.status, j: await r.json().catch(() => ({})) };
}
const made = await call('POST', '/rooms', { game: 'trivia', mode: 'points', rounds: 5, secs: 15 });
ok(made.status === 200, `made room ${made.j.code}`);
const code = made.j.code, H = { 'X-Party-Host': made.j.host };
let st = (await call('GET', `/rooms/${code}`, null, H)).j;
ok(st.max === 50 && st.stream && st.stream.on === false && st.stream.safe === true && st.stream.look === 'full', 'new room: 50 max, stream off, Stream-safe on by default');
const first = await call('POST', `/rooms/${code}/join`, { name: 'fuckface' });
ok(first.status === 200, 'a sweary name can join (swearing is allowed)');
for (let i = 2; i <= 50; i++) await call('POST', `/rooms/${code}/join`, { name: 'P' + i });
let j51 = await call('POST', `/rooms/${code}/join`, { name: 'P51' });
ok(j51.status === 409 && /full/.test(j51.j.message), `51st is told the room is full: ${j51.j.message}`);
const notHost = await call('POST', `/rooms/${code}/host`, { action: 'stream', on: true });
ok(notHost.status === 403, 'only the host can turn streamer mode on');
st = (await call('POST', `/rooms/${code}/host`, { action: 'stream', on: true, look: 'clear' }, H)).j;
ok(st.stream.on && st.stream.look === 'clear' && st.stream.safe && st.max === 200, 'streamer mode on: max 200, transparent look');
j51 = await call('POST', `/rooms/${code}/join`, { name: 'P51' });
ok(j51.status === 200, '51st joins once streamer mode is on');
const ov = (await call('GET', `/rooms/${code}?ov=1`)).j;
const plain = (await call('GET', `/rooms/${code}`)).j;
ok(ov.players.some((p) => p.name === 'f*******'), 'overlay poll stars the sweary name');
ok(plain.players.some((p) => p.name === 'fuckface'), 'normal poll shows it as typed');
ok(ov.code === code, 'overlay poll keeps the room code');
st = (await call('POST', `/rooms/${code}/host`, { action: 'stream', safe: false }, H)).j;
const ov2 = (await call('GET', `/rooms/${code}?ov=1`)).j;
ok(ov2.players.some((p) => p.name === 'fuckface'), 'Stream-safe off: overlay shows it as typed');
const hv = (await call('GET', `/rooms/${code}`, null, H)).j;
const target = hv.players.find((p) => p.name === 'fuckface');
const ren = await call('POST', `/rooms/${code}/host`, { action: 'rename', player: target.id, name: 'Player One' }, H);
ok(ren.status === 200 && ren.j.players.some((p) => p.name === 'Player One'), 'host renames a player');
const kick = await call('POST', `/rooms/${code}/host`, { action: 'kick', player: target.id }, H);
ok(kick.status === 200 && kick.j.players.length === 50, 'host kicks a player');
// New players each game: 'again' clears the room.
const tok = (await call('POST', `/rooms/${code}/join`, { name: 'Returner' })).j.token;
st = (await call('POST', `/rooms/${code}/host`, { action: 'stream', fresh: true }, H)).j;
ok(st.stream.fresh === true, 'host turns on New players each game');
await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H);
await call('POST', `/rooms/${code}/host`, { action: 'end' }, H);
const again = await call('POST', `/rooms/${code}/host`, { action: 'again' }, H);
ok(again.status === 200 && again.j.phase === 'lobby' && again.j.players.length === 0, 'play again clears every player');
const code2 = again.j.code;
ok(code2 && code2 !== code, `play again gives a new room code (${code} -> ${code2})`);
const old = await call('GET', `/rooms/${code}`, null, { 'X-Party-Token': tok });
ok(old.status === 404 && old.j.code === 'moved', 'an old phone is told to get the new code from the stream');
const oldJoin = await call('POST', `/rooms/${code}/join`, { name: 'Late' });
ok(oldJoin.status === 404, 'the old code no longer joins');
const mv = await call('GET', `/rooms/${code}/moved`);
ok(mv.j.code === code2, 'the overlay can find the new code');
const back = await call('POST', `/rooms/${code2}/join`, { name: 'Returner' });
ok(back.status === 200, 'people join the next game with the new code');
const hv2 = await call('GET', `/rooms/${code2}`, null, H);
ok(hv2.j.host === true, 'the host token still works on the new code');
const page = await (await fetch(`${site}/stream/${code2}/`)).text();
ok(page.includes('"stream":true') && page.includes('gcs-lb') && page.includes('"overlay":true'), '/stream/CODE serves the overlay');
const tv = await (await fetch(`${site}/tv/${code2}/`)).text();
ok(tv.includes('"stream":false') && tv.includes('"overlay":false'), '/tv/CODE is unchanged (no overlay)');
const host = await (await fetch(`${site}/trivia/`)).text();
ok(host.includes('gcs-obs') && host.includes('gcs-panel') && host.includes('GCHooks'), 'game page has the OBS Source button and panel');
const badKey = await call('GET', '/stream/0123456789abcdef0123');
ok(badKey.status === 404, 'unknown permanent key is refused');
const me = await call('GET', '/me/stream');
const opt = await call('POST', '/me/streamer', { on: true });
ok(opt.status === 401 || opt.status === 403, 'opting in as a streamer needs sign-in');
ok(me.status === 401 || me.status === 403, 'permanent link needs sign-in');
console.log(failures ? `\n${failures} failed` : '\nall ok');
process.exit(failures ? 1 : 0);
