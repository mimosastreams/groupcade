# Streamer mode

A streamer adds one OBS Browser Source and their chat plays along from their phones.

## For the streamer
1. Host a game as usual (web or app) and tap **Stream** at the top.
2. Turn on **Streamer mode**: the room holds up to 200 players instead of 50. Player 201 is told the room is full.
3. Copy the **OBS link**. In OBS: Sources, +, Browser, paste the link, size 1920 × 1080.
   - Signed in: the link is permanent (`/stream/<key>/`). It always shows the newest game that host has open, and a "Games starting soon" card in between, so it's set up in OBS once. **Make a new OBS link** replaces it if it leaks.
   - Guest: the link is for that room only (`/stream/CODE/`).
4. Pick a **Look**: Full scene (the TV screen) or Transparent (cards over gameplay).
5. **Stream-safe** (on by default): swears are starred out on the overlay only. Phones show what was typed. Slurs are refused everywhere, as before (GC_Filter::blocked).
6. **New room each game** (off by default, only with Streamer mode on): when the host starts the next game, the room gets a new code and is emptied, so people who missed a spot get a fair shot. Old phones are told to get the new code from the stream; the overlay and the host's screen follow the new code on their own.
7. Kick or rename anyone from the same panel, at any point in the game.

My Account has a **Streamer?** card. Hosts opt in first ("Streamer? Click here to get your OBS link"; user meta gc_streamer, kept for later streamer features), then get the permanent OBS link (copy, make a new one) and **Host a stream game now**, which opens the game picker (/host/?stream=1); the room it makes starts in streamer mode with the Stream panel open.

The OBS Source button sits next to "Show on TV" on the web host screen (it was a "Stream" button at the top, which read as streaming to the TV). It opens the OBS Source panel. The iPhone/Android app's host screen is native and doesn't have it yet (it needs an app update); streamers host from a browser.

The overlay is display-only. The streamer runs the game from their phone, another tab or the app.

## How it works
- Room settings live in the room state as `stream` (on, look, safe); `GC_Room::stream()`, host action `stream`. Views include `max` and `stream`.
- The join corner (QR + code) shows only on the end screen, before the next game. Never during a game (the lobby has its own big code).
- The overlay is the game's TV view with `CFG.stream`; it polls with `?ov=1`, and when Stream-safe is on the server runs the view through `GC_Filter::star_view()`.
- `assets/stream.html` (added to every game page by `GC_Stream::snippet()`) adds the overlay's join corner, the idle card, the transparent look and the host's Stream panel. Game pages hand it `window.GCHooks` and call `GCStream.state(st)` after each poll.
- Players in a streamer-mode room poll half as often (200 phones instead of 50).
- No stream delay setting: every phone shows the question, so viewers on a delay still answer in time.
- OBS adds its own CSS to every Browser Source (`body { background-color: rgba(0,0,0,0); margin: 0px auto; overflow: hidden; }`), after ours. `body.stream{background-color:var(--paper)}` keeps the navy on Full scene; before 1.16.1 the page went cream and white text disappeared.
- TV and overlay screens fit any size (1.16.1): each game's `tvFit()` keeps the lobby join link on one line (shrinks it), and on the end screen hides score rows past the 3rd, then zooms out, until it fits. On the overlay end screen the winner column is narrower so the scores clear the join corner. Check with `node plugin/tests/tv-layout-shots.mjs plugin/groupcade /tmp/shots`.
- Long trivia questions fit too (1.16.2): `fitQuestion()` in trivia shrinks the question text (down to 3.6vh), then the answer tiles, until the bottom row (locked-in bar, "Fastest right answer") is back on screen. Check with `GAMES=trivia PHASES=q,rev node plugin/tests/tv-layout-shots.mjs plugin/groupcade /tmp/shots`.
- 1.16.3: Scribble Squad's Best in show voting picks the column count and sketch size that fit (`fitGallery()`; check with `GAMES=scribble PHASES=best N=7`). Long names shrink instead of being cut or broken on award stickers and the stream leaderboard strip (`fitBoard()` in stream.html); check with `LONGNAMES=1` (16 characters, the join limit). Trivia TV standings scores were white on white (inline `color:var(--text)`), now ink.
- Test: `node plugin/tests/stream-smoke.mjs http://127.0.0.1:8899` (about 55 joins from one IP; the join limit is 80 per 10 min).

## Player stats and the overlay leaderboard (1.15.0)

Players who join signed in are saved per game, and streamers get "Your stream players" on My Account and an optional top 5 on the overlay end screen. See [PLAYER-STATS.md](PLAYER-STATS.md).
