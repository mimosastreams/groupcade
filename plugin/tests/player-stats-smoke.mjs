// Player sign-in and saved stats (plugin 1.15.0). Run: node plugin/tests/player-stats-smoke.mjs http://127.0.0.1:8899
// Needs plugin/tests/gc-test-helpers.php as a mu-plugin (sign-in codes and setting scores).
const site = (process.argv[2] || 'http://127.0.0.1:8899').replace(/\/$/, ''), api = site + '/wp-json/groupcade/v1';
let fails = 0; const ok = (c, m) => { console.log((c ? '  ok   ' : '  FAIL ') + m); if (!c) fails++; };
async function call(method, path, body, headers = {}) {
  const h = { 'X-Groupcade': '1', ...headers }; if (body) h['Content-Type'] = 'application/json';
  const r = await fetch(api + path, { method, headers: h, body: body ? JSON.stringify(body) : undefined });
  return { status: r.status, j: await r.json().catch(() => ({})), fast: r.headers.get('x-groupcade-fast') };
}
const S = (tok) => ({ 'X-Groupcade-Session': tok });
async function account(email, username) {
  await call('POST', '/auth/email/start', { email });
  const code = (await (await fetch(site + '/wp-json/gctest/v1/code?email=' + encodeURIComponent(email))).json()).code;
  const tok = (await call('POST', '/auth/email/verify', { email, code })).j.session;
  if (username) await call('POST', '/me', { username }, S(tok));
  return tok;
}
const t = Date.now() % 100000;
const host = await account(`streamer${t}@example.com`, `Streamer${t}`);
const p1 = await account(`p1${t}@example.com`, `Ace_${t}`);
const p2 = await account(`p2${t}@example.com`, `Bee_${t}`);
const p3 = await account(`p3${t}@example.com`, `Cee_${t}`);
const nouser = await account(`nouser${t}@example.com`);
await call('POST', '/me/streamer', { on: true }, S(host));

const made = await call('POST', '/rooms', { game: 'trivia', mode: 'points', rounds: 5, secs: 15 }, S(host));
const code = made.j.code, H = { 'X-Party-Host': made.j.host };
let st = (await call('POST', `/rooms/${code}/host`, { action: 'stream', on: true }, H)).j;
ok(st.stream.lb === 'stream', 'stream rooms show "this stream" on the overlay by default');

const guest = await call('POST', `/rooms/${code}/join`, { name: `Bee_${t}` });
ok(guest.status === 200 && guest.j.acct === false, 'a guest can type any name, even a username');
const j1 = await call('POST', `/rooms/${code}/join`, { name: 'whatever', account: 1 }, S(p1));
ok(j1.status === 200 && j1.j.name === `Ace_${t}` && j1.j.acct === true, 'signed-in join plays as the username: ' + j1.j.name);
const j2 = await call('POST', `/rooms/${code}/join`, { account: 1 }, S(p2));
ok(j2.status === 200 && j2.j.name === `Bee_${t}`, 'the account keeps its name when a guest typed it');
const j1b = await call('POST', `/rooms/${code}/join`, { account: 1 }, S(p1));
ok(j1b.status === 200 && j1b.j.token !== j1.j.token, 'same account on another phone moves, no second player');
const g2 = await call('POST', `/rooms/${code}/join`, { name: 'Guesty' });
const nu = await call('POST', `/rooms/${code}/join`, { account: 1 }, S(nouser));
ok(nu.status === 409 && nu.j.code === 'username', 'an account without a username is asked to pick one');
const out = await call('POST', `/rooms/${code}/join`, { account: 1 });
ok(out.status === 401, 'account join without a session is refused');
let hv = (await call('GET', `/rooms/${code}`, null, H)).j;
ok(hv.players.length === 4, '4 players (no duplicate for the moved phone)');
ok(hv.players.some((p) => p.name === `Bee_${t} 2` && !p.a), 'the guest became "name 2"');
ok(hv.players.filter((p) => p.a).length === 2, 'signed-in players carry the check-mark flag');
const me1 = (await call('GET', `/rooms/${code}`, null, { 'X-Party-Token': j1b.j.token })).j;
ok(me1.acct === true, 'a signed-in player\'s view says their games are saved');

await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H);
for (const [name, score] of [[`Ace_${t}`, 300], [`Bee_${t}`, 100], [`Bee_${t} 2`, 200], ['Guesty', 50]])
  await fetch(site + '/wp-json/gctest/v1/score', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ code, name, score }) });
const late = await call('POST', `/rooms/${code}/join`, { account: 1 }, S(p3));
ok(late.status === 200, 'a signed-in player joins mid-game (watches this one)');
const end = await call('POST', `/rooms/${code}/host`, { action: 'end' }, H);
ok(end.j.phase === 'end', 'host ends the game');
ok(end.j.lb && end.j.lb.top.length === 2 && end.j.lb.top[0].name === `Ace_${t}` && end.j.lb.top[0].wins === 1, 'overlay top 5 is ready in the room: ' + JSON.stringify(end.j.lb && end.j.lb.top));
const s1 = (await call('GET', '/me/stats', null, S(p1))).j;
ok(s1.all.games === 1 && s1.all.wins === 1 && s1.games[0].best === 1 && s1.games[0].title === 'Trivia', 'winner: 1 game, 1 win');
ok(s1.streams.length === 1 && s1.streams[0].name === `Streamer${t}`, 'winner sees the streamer they played with');
const s2 = (await call('GET', '/me/stats', null, S(p2))).j;
ok(s2.all.games === 1 && s2.all.wins === 0 && s2.games[0].best === 3 && s2.all.top3 === 1, 'third place saved');
const s3 = (await call('GET', '/me/stats', null, S(p3))).j;
ok(s3.all.games === 0, 'joined mid-game: nothing saved for that game');
const board = (await call('GET', '/me/stream/players?period=stream', null, S(host))).j;
ok(board.players.length === 2 && board.players[0].name === `Ace_${t}` && board.players[1].name === `Bee_${t}`, 'streamer table, this stream: ' + board.players.map((p) => p.name).join(', '));
const month = (await call('GET', '/me/stream/players?period=month&game=trivia', null, S(host))).j;
ok(month.players.length === 2, 'streamer table, this month, trivia');
const notStreamer = await call('GET', '/me/stream/players', null, S(p1));
ok(notStreamer.status === 403, 'only streamers get the players table');

// A guest signs in on the end screen.
const att = await call('POST', `/rooms/${code}/me/account`, null, { 'X-Party-Token': g2.j.token, ...S(p3) });
ok(att.status === 409 && att.j.code === 'twice', 'can\'t attach an account that is already in the room');
const p4 = await account(`p4${t}@example.com`, `Dee_${t}`);
const att2 = await call('POST', `/rooms/${code}/me/account`, null, { 'X-Party-Token': g2.j.token, ...S(p4) });
ok(att2.status === 200 && att2.j.saved === true && att2.j.name === `Dee_${t}`, 'guest signs in after the game: last game saved, plays on as username');
const s4 = (await call('GET', '/me/stats', null, S(p4))).j;
ok(s4.all.games === 1 && s4.games[0].best === 4, 'their 4th place counts');
hv = (await call('GET', `/rooms/${code}`, null, H)).j;
const ace = hv.players.find((p) => p.name === `Ace_${t}`);
await call('POST', `/rooms/${code}/host`, { action: 'rename', player: ace.id, name: 'Renamed' }, H);
hv = (await call('GET', `/rooms/${code}`, null, H)).j;
ok(hv.players.some((p) => p.name === 'Renamed' && !p.a), 'host rename makes them a guest for this room');

// Off-stream games count for the player, not the streamer's board.
await call('POST', `/rooms/${code}/host`, { action: 'stream', on: false }, H);
await call('POST', `/rooms/${code}/host`, { action: 'again' }, H);
await call('POST', `/rooms/${code}/host`, { action: 'start', now: 1 }, H);
await call('POST', `/rooms/${code}/host`, { action: 'end' }, H);
const s2b = (await call('GET', '/me/stats', null, S(p2))).j;
ok(s2b.all.games === 2, 'off-stream game counts in the player\'s own stats');
const board2 = (await call('GET', '/me/stream/players?period=all', null, S(host))).j;
ok(board2.players.find((p) => p.name === `Bee_${t}`).games === 1, 'but not on the streamer\'s board');
const poll = await call('GET', `/rooms/${code}`, null, { 'X-Party-Token': j2.j.token });
ok(poll.status === 200 && poll.j.acct === true, 'room checks still answer' + (poll.fast ? ' (fast path)' : ''));

const clr = (await call('POST', '/me/stats/clear', null, S(p2))).j;
ok(clr.cleared === 2 && (await call('GET', '/me/stats', null, S(p2))).j.all.games === 0, 'Clear my stats');
const del = await call('POST', '/me/delete', null, S(p1));
ok(del.status === 200, 'deleting an account');
const board3 = (await call('GET', '/me/stream/players?period=all', null, S(host))).j;
ok(!board3.players.some((p) => p.name === `Ace_${t}`), 'removes them from the streamer\'s board');
console.log(fails ? `\n${fails} failed` : '\nall ok');
process.exit(fails ? 1 : 0);
