# Players who sign in, and streamer stats (plugin 1.15.0)

Dylan's call (2026-12-10): streamers want to keep player stats over time, but guests can type any
name, so stats only work for players who sign in. Signing in stays optional and joining stays fast.

## What players see

- **Join screen, signed out:** the same name field and Join button as before, plus a line under the
  card: "Want your wins saved? Sign in". It goes to `/account/?for=player&next=<this room>`, which
  says what's saved and who sees it, and sends them straight back once they're in (after picking a
  username if they're new).
- **Join screen, signed in:** "Playing as <username>" with a check mark, and Join. "Play as a guest
  instead" is under the card (for a shared phone).
- **In the room:** a signed-in player's name is their username, with a check mark on phones, the TV,
  the OBS overlay and the host screens. If a guest typed that username first, the guest becomes
  "name 2". The same account joining from a second phone moves to that phone (no second player).
  If the host renames a signed-in player, they play the rest of that room as a guest.
- **End screen:** "Saved to your stats" for signed-in players. Guests get "Save this game to your
  stats?": signing in saves the game that just ended and every game after it (`?psave=1`).
- **My Account > Your stats:** games, wins, top-3 finishes and best place per game, the streamers
  they've played with, and **Clear my stats**.

## What streamers see

- **My Account > Your stream players** (only with the Streamer opt-in): every signed-in player in
  their stream rooms, ranked by wins, then top-3 finishes, then games. Tabs for This stream, This
  month and All time, a game filter, search, and Copy as CSV.
- **Only stream rooms count** (Dylan, 2026-12-10): the streamer's own rooms with streamer mode on.
  Players' own stats count every room.
- **This stream** = games since the first stream game after 4 hours without one
  (`GC_Results::GAP`).
- **OBS overlay:** a top-5 strip at the bottom of the end screen ("Stream leaderboard"), never
  mid-game. In the host's Stream panel: Leaderboard on stream = Off, This stream (default), Month or
  All time.

## How it works

- `wp_gc_results`: one row per signed-in player per finished game (match, player, host, stream
  flag, game, place, players, score, won, ended). Ties share a place. Written in one insert when a
  game ends (`GC_Game::close_match()` → `GC_Results::record()`), even for 200 players. Players who
  joined after the game started (player id above `$s['gp']`) get no row. A game ended before any
  round finished isn't saved.
- `wp_gc_players.uid`: the account, set once at join (`POST /rooms/CODE/join` with `account: 1`).
  The room checks phones make every second (`GC_Fast`) never read accounts or results: the check
  mark (`a: 1`) and "your games are saved" (`acct`) come from the player row the poll already reads.
- The overlay's top 5 is worked out when a game ends (and when the streamer changes the setting)
  and kept in the room state (`$s['lb']`), so polls run no leaderboard query.
- REST: `POST /rooms/CODE/me/account` (guest signs in on the end screen), `GET /me/stats`,
  `POST /me/stats/clear`, `GET /me/stream/players?period=stream|month|all&game=`.
- Deleting an account deletes its results; a deleted streamer's players keep their own stats.
- The app passes its sign-in to the player page (`window.GROUPCADE_SESSION`), so app users join as
  themselves. That part ships with an EAS Update.
- Privacy page: new "Players who sign in" section. A live page that still has the old built-in text
  is updated automatically (`GC_Legal::update_privacy()`); an edited one is left alone.

Test: `node plugin/tests/player-stats-smoke.mjs http://127.0.0.1:8899` (needs
`plugin/tests/gc-test-helpers.php` as a mu-plugin).

## Store privacy answers to update (Dylan)

Player results are now linked to an account, so both stores' privacy answers need one more type.

**App Store Connect:** Apps > Groupcade > App Privacy (left sidebar) > next to Data Types, **Edit**.
Tick **Gameplay Content** (under User Content) > Save. Then click **Gameplay Content** in the list
and answer: purpose **App Functionality** only; linked to the user's identity **Yes**; used for
tracking **No** > Save. Then **Publish** at the top right of the App Privacy page. No new build is
needed.

**Google Play Console:** open Groupcade, type **App content** in the console's search bar and open
it, then **Data safety** > **Manage** (or Start/Edit). Go **Next** to the data types page, and in
**App activity** tick **Other actions** (game results). Next, then for Other actions: collected
**Yes**, shared **No**, processed ephemerally **No**, **Optional**, purpose **App functionality**.
Next, then **Save**. On the "delete data without deleting the account" question, Yes is now true
(Clear my stats).
