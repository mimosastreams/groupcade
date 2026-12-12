// "Join the next room" smoke test against a running site.
//   node plugin/tests/next-room-smoke.mjs http://127.0.0.1:8899
// The host switches the room to another game (same code, everyone stays in), or leaves a room for a new one: the old room's phones see the new code (state.next),
// only the real host can link rooms, and streamer mode's "New room each game" tells old phones
// the new code (error data.next).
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

const a = (await call('POST', '/rooms', { game: 'trivia', mode: 'points', rounds: 5, secs: 15 })).j;
ok(!!a.code, `room A ${a.code}`);
const p1 = (await call('POST', `/rooms/${a.code}/join`, { name: 'Ann' })).j;
const p2 = (await call('POST', `/rooms/${a.code}/join`, { name: 'Bo' })).j;
await call('POST', `/rooms/${a.code}/host`, { action: 'start' }, { 'X-Party-Host': a.host });
await call('POST', `/rooms/${a.code}/host`, { action: 'end' }, { 'X-Party-Host': a.host });
let st = (await call('GET', `/rooms/${a.code}`, null, { 'X-Party-Token': p1.token })).j;
ok(st.phase === 'end' && st.next === null, 'room A ended, no next room yet');
const h1 = st.h;

// Someone who is not the host can't point room A's players anywhere.
const evil = (await call('POST', '/rooms', { game: 'trivia', from: a.code, from_host: 'nope' })).j;
st = (await call('GET', `/rooms/${a.code}`, null, { 'X-Party-Token': p1.token })).j;
ok(st.next === null, `a wrong host token doesn't link (made ${evil.code})`);

// The host makes a new room (another game) from room A.
const b = (await call('POST', '/rooms', { game: 'baloney', from: a.code, from_host: a.host })).j;
ok(!!b.code && b.game === 'baloney', `room B ${b.code} (baloney)`);
const same = (await call('GET', `/rooms/${a.code}?h=${h1}`, null, { 'X-Party-Token': p2.token })).j;
ok(!same.same, 'a phone polling with its last hash gets the whole room again');
ok(same.next && same.next.code === b.code && same.next.game === 'baloney', 'room A now shows next = room B');
const tv = (await call('GET', `/rooms/${a.code}`)).j;
ok(tv.next && tv.next.code === b.code, 'the TV view sees it too');

// One tap: join B with the same name.
const jb = await call('POST', `/rooms/${b.code}/join`, { name: 'Ann' });
ok(jb.status === 200 && jb.j.token, 'Ann joins room B');

// Streamer "New room each game": an old phone polling the old code learns the new one.
const c = (await call('POST', '/rooms', { game: 'trivia', mode: 'points', rounds: 5, secs: 15 })).j;
const H = { 'X-Party-Host': c.host };
const cp = (await call('POST', `/rooms/${c.code}/join`, { name: 'Cy' })).j;
await call('POST', `/rooms/${c.code}/host`, { action: 'stream', on: true, fresh: true }, H);
await call('POST', `/rooms/${c.code}/host`, { action: 'start' }, H);
await call('POST', `/rooms/${c.code}/host`, { action: 'end' }, H);
const again = (await call('POST', `/rooms/${c.code}/host`, { action: 'again' }, H)).j;
ok(again.code && again.code !== c.code, `stream room recoded ${c.code} -> ${again.code}`);
const moved = await call('GET', `/rooms/${c.code}`, null, { 'X-Party-Token': cp.token });
ok(moved.status === 404 && moved.j.code === 'moved' && moved.j.data && moved.j.data.next === again.code, 'old code answers moved with data.next = new code');

// Switch game: same room, same players, another game.
const d = (await call('POST', '/rooms', { game: 'trivia', mode: 'points', rounds: 5, secs: 15 })).j;
const DH = { 'X-Party-Host': d.host };
const dp = (await call('POST', `/rooms/${d.code}/join`, { name: 'Dee' })).j;
await call('POST', `/rooms/${d.code}/join`, { name: 'Eli' });
await call('POST', `/rooms/${d.code}/host`, { action: 'start' }, DH);
const mid = await call('POST', `/rooms/${d.code}/host`, { action: 'switch', game: 'scribble' }, DH);
ok(mid.status === 409, 'no switching in the middle of a game');
await call('POST', `/rooms/${d.code}/host`, { action: 'end' }, DH);
const notHost = await call('POST', `/rooms/${d.code}/host`, { action: 'switch', game: 'scribble' });
ok(notHost.status === 403, 'only the host can switch games');
const sw = await call('POST', `/rooms/${d.code}/host`, { action: 'switch', game: 'scribble', rounds: 2, secs: 60 }, DH);
ok(sw.status === 200 && sw.j.game === 'scribble' && sw.j.phase === 'lobby' && sw.j.code === d.code, 'switched to Scribble Squad, same code, lobby');
const ds = (await call('GET', `/rooms/${d.code}`, null, { 'X-Party-Token': dp.token })).j;
ok(ds.game === 'scribble' && ds.me && ds.me.name === 'Dee' && ds.players.length === 2, 'players are still in, as the new game');
const go = await call('POST', `/rooms/${d.code}/host`, { action: 'start' }, DH);
ok(go.status === 200 && go.j.phase !== 'lobby', `the new game starts (${go.j.phase})`);
await call('POST', `/rooms/${d.code}/host`, { action: 'end' }, DH);
const back = await call('POST', `/rooms/${d.code}/host`, { action: 'switch', game: 'trivia', mode: 'survive', rounds: 0, secs: 15 }, DH);
ok(back.status === 200 && back.j.game === 'trivia' && back.j.players.every((p) => p.alive !== false), 'and back to Trivia, everyone in');

console.log(failures ? `\n${failures} failed` : '\nall passed');
process.exit(failures ? 1 : 0);
