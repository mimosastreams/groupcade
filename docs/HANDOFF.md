# Groupcade handoff brief (from the Mimosa project, 2026-11-26)

**What it is:** Groupcade, a standalone party games app and site, not Mimosa-branded. Game one is the party trivia game from mimosa.gg/party, renamed just "Trivia". It should be built so more party games can be added later.

**Name and domains:** Groupcade is the brand, at groupcade.com. It's live as a fresh WordPress install on Pressable/WP Cloud ("My WordPress Site", nothing built yet). Dylan also owns gametogethr.com and game2night.com, which should redirect to groupcade.com.

**Repo:** https://github.com/mimosastreams/groupcade (empty or new). The Mimosa app repo (mimosastreams/mimosa-app) is reference only. Don't add Groupcade to it.

**Main goal: iPhone to TV.** Everyone who played asked for a way to put the game on the TV from an iPhone. Safari can't do that for a web page, so it needs a native app:
- Only the host installs the app. Players still join in their phone browser with a 6-character code (letters and numbers) or a link, no install.
- AirPlay second screen: add the UIWindowSceneSessionRoleExternalDisplayNonInteractive scene in Info.plist and a small Swift scene delegate that shows a WKWebView of the room's TV view (the ?code=XXXX&tv=1 page). The host's phone stays the controller. Expo SDK 58 uses the scene lifecycle, and ExpoAppDelegate doesn't override configurationForConnecting, so the plist route works.
- The party page posts {code} to window.ReactNativeWebView when an app flag is set, so the app learns the room code.
- Apple rejects apps that are only a wrapped website, so host screens (create room, settings, lobby with QR, start) should be native.
- Later: Chromecast through Google Cast with the TV page as the receiver ($5 Cast registration), then Android once Dylan has a Google Play account. Any TV browser can already open the /tv page with a code.

**Recommended stack:**
- Backend: a renamed copy of the party WordPress plugin on groupcade.com.
- App: Expo (the same stack as the Mimosa app and SeenSort), with a new bundle ID and a new Expo project.
- Dylan runs store builds and submits himself, on his existing Apple developer account (to be confirmed).

**Game as it is today (mimosa-party 0.8.3, live at mimosa.gg/party and /party/tv):**
- Host makes a room and gets a code, link and QR. Players join on their phones and answer there.
- Two modes. Survival: a wrong answer puts you out, and if everyone misses, nobody goes out. Points: a 5-second read period first.
- Question time is 15, 20 or 30 seconds, and the reveal shows for 7 seconds. Rounds are 10, 15 or 20, or "until one left". Questions get harder through the game (easy, then medium, then hard).
- Also built: a host category picker, a specialty Christmas Movies category that's off by default, swipe-to-lock answers, trash talk chat, a still-in bar, and a stats page.
- Limits: 50 players per room, rooms deleted 2 hours after the last activity.
- REST namespace mimosa-party/v1: rooms, join, answer, host actions, leave. Phones poll about once a second. Own tables, wp_mpt_rooms and wp_mpt_players.
- It must stay separate from the Twitch stream's Survive Trivia scores and records. The MIMOSA category (questions about Dylan) is excluded.

**Where the code lives (Mimosa project files, not visible to the new project):**
- Plugin source: /mnt/project-files/site/mimosa-party/ (mimosa-party.php, includes/, assets/app.html, data/questions.txt with about 2,668 lines of questions)
- Zips: /mnt/project-files/site/mimosa-party-0.8.3.zip
- Question format: Easy|Medium|Hard | Category | Question | Right | Wrong | Wrong | Wrong
- To move it over, push the plugin source into the groupcade repo from the Mimosa project, or upload the 0.8.3 zip to the new project.

**Keep mimosa.gg/party live** as it is.

**Open questions for Dylan:** free or a one-time unlock, whether he has an Apple TV or AirPlay TV to test on, and which Apple developer account to use.

## Status (2026-11-27)

- **Plugin:** `plugin/groupcade/` is the Groupcade version of the party plugin, set up for more games
  (core in `includes/`, Trivia in `games/trivia/`). Pages `/trivia/` and `/tv/`, REST `groupcade/v1`.
  Install steps and the domain redirects are in `docs/DEPLOY.md`.
- **iPhone app:** `app/` (Expo SDK 58). Native host screens, AirPlay second screen through the
  `UIWindowSceneSessionRoleExternalDisplayNonInteractive` scene in `app/modules/groupcade-tv/`.
  The page's app flag is `window.GROUPCADE_APP` and it posts `{groupcade:1, type:'room', game, code, role}`.
  Bundle ID `com.groupcade.app` until Dylan says otherwise.
- **Brand (plugin 1.2.0):** the TV mascot and three phone friends, files in `brand/`. Home page is
  design C "Sticker Book"; every word and picture is edited on Pages > Home with ACF
  (`GC_Home::fields()` lists them; `GC_Home_Fields` builds the ACF field group from that list).
- **Admin (plugin 1.3.0):** a top-level Groupcade menu: Questions (post type `gc_question`,
  categories `gc_question_cat`), Analytics and Settings. Trivia reads questions from there.
  - Later question batches (plugin 1.18.6): `games/trivia/data/update-N.txt`, applied once to the posts by
    `GC_Trivia_Questions::update_step()`. Raise `LATEST` for a new file, and put the same changes in
    `questions.txt` for new sites. Questions edited in the admin are skipped.
  - Specialty categories (plugin 1.19.3): Christmas Movies and Video Games, listed in `GC_Trivia_Bank::SPECIALTY`.
    They start off for every new room, even if the host used them last time, and "All" leaves them alone.
  - Levels: Easy means about three in four people at a party get it, Medium about half, Hard under 40%.
  - Real answers (plugin 1.19.0, Dylan 2027-01-01): `GC_Trivia_Ratings` adds up right, wrong and no answer
    per question (table `gc_question_stats`, totals only, nothing about players). Groupcade > Question
    ratings suggests level changes for an admin to approve, and the site emails the admin address on the
    1st of the month if any are waiting. The cut-offs are constants at the top of the class. Approved levels
    live on the site only, not in `questions.txt`.
- **Games two and three (plugin 1.6.0, 2026-11-28):** Phony Baloney (`games/baloney/`, page
  `/baloney/`) and Scribble Squad (`games/scribble/`, page `/scribble/`), from the mockups Dylan
  approved. Both work with the same room codes, `/tv/`, Chromecast and AirPlay mirroring as Trivia.
  - Phony Baloney: six categories (Fill the Blank, Weird Word, Stands For, Who's That?, Movie Plot,
    Strange Law). Prompts are the post type `gc_baloney` under Groupcade > Fake answer prompts; the
    featured image is the picture (photos and posters must be public domain or licensed). Built-in
    prompts in `games/baloney/data/prompts.txt` are imported once.
  - Scribble Squad: prompts are one list under Groupcade > Drawing prompts (option
    `gc_scribble_prompts`, built-in list in `games/scribble/data/prompts.txt`). Sketches are kept in
    transients (`gc_sk_<room>_<round>_<player>`, 3 hours), not in the room state.
  - The app has native host screens for all three games (`app/src/games/<slug>/`). The host can
    play too right on the host screen: write fakes and vote, or draw on a pad and guess. Shared host
    pieces are in `app/src/games/shared/`. Tests: `plugin/tests/baloney-smoke.mjs` and `scribble-smoke.mjs`.
- **Game four, Charades (plugin 1.18.0, Dylan 2026-12-25 "Launch the charade game"):** `games/charades/`,
  page `/charades/`. One player at a time gets a secret prompt on their phone and acts it out; everyone
  else types guesses. Phases: ready (10 s: the actor can start early or swap twice), show (45, 60 or
  90 s), srev, and board after each round. A right guess scores 300 to 900 by speed and the actor gets
  200 for each. Players can choose "I'll just guess". At most 8 actors a round, least-acted first; in
  stream rooms players only act if they opt in. Needs 2 players (`GC_Game::can_start()`).
  - Prompts: one list under Groupcade > Charades prompts (option `gc_charades_prompts`, built-in list in
    `games/charades/data/prompts.txt`), one per line as `category: prompt | other answer; other answer`.
    Used prompts are remembered for 30 days per host network (transient `gc_cha_used_<ip hash>`).
  - The prompt only goes to the actor, and to players who already guessed it. The TV and host never get
    it before the answer shows.
  - Tests: `plugin/tests/charades-smoke.mjs` and `charades-judge-test.php`.
- **Picking a game (plugin 1.8.0, Dylan 2026-11-29):** one Host button, then a "Pick a game" screen,
  on both the site and the app. Site: every Host link goes to `/host/` (GC_Home::host_html, built
  from home.html's top bar and footer; its words are on Pages > Home under "Pick a game page"), and
  each game page has a "Pick a different game" link back to it. App: home has one "Host a game"
  button that opens `app/src/app/host.tsx`.
- **Room codes (plugin 1.9.0, Dylan 2026-12-01):** 6 characters from consonants and digits 2-9
  (`GC_Room::LETTERS`), so no vowels (no words) and none of 0, O, 1, I or L (easy to misread on a TV).
  Typing is case-insensitive. Server routes and links also accept the old 4-letter codes so rooms
  open at deploy time keep working until they expire; new rooms are always 6. The app's join box
  changed too, so it needs a new EAS build.
- **Dark mode (plugin 1.20.0, Dylan 2027-01-01):** game pages and the app, see `docs/DARK-MODE.md`.
- **The host leaves (plugin 1.21.0, Dylan 2027-01-01):** when the host chooses to leave (logo, footer link, Leave and
  close room, New room, or the app's back and close buttons), we ask first, then the room closes (`GC_Room::close`) and
  every player lands on a code screen. A game in progress is ended first, so its result is saved. A locked phone, a
  refresh, a closed tab or a lost connection never closes the room, because the site can't tell those from a host who is
  coming right back. Page part: `assets/leave.html` and `askCode()` in each game. Test: `plugin/tests/host-leaves.mjs`.
- **"Go!" never traps anyone (plugin 1.21.1, 2027-01-01):** the countdown doesn't cover the join form (that page reads
  the room once and doesn't follow it, so "Go!" never lifted there), "Go!" lifts after 4 seconds at most, and a room check
  with no answer is asked again after 8 seconds. Test: `plugin/tests/stuck-go.mjs`.
- **Full audit (plugin 1.22.0, 2027-01-01):**
  - Host actions run under the room lock on a fresh copy (`GC_Rest::host`), so a tap never wipes out a guess or phase
    change. `GC_Room::lock()` can be taken again in the same request.
  - `next` carries `t0`, the start of the step the host was looking at; a stale one is ignored. Without it (older apps)
    it works as before.
  - Players' phones check in (`seen` in the players table, written at most every 15 s). After 40 s of silence a phone is
    away: the host sees 💤, no phase waits for it, and in Charades that player goes last in the round.
  - When someone leaves mid-step the game re-checks whether everyone is in (`GC_Game::player_gone`).
  - Anonymous stats and script errors for Groupcade > Analytics: `GC_Health` and `assets/health.html`.
  - Test: `plugin/tests/robust.mjs` (needs `gc-test-helpers.php`). Tests are safe to run side by side on MySQL or
    MariaDB; on SQLite, writes at the same moment can fail with "database is locked", which the live site never has.
- **Still open:** free or a one-time unlock; an Apple TV or AirPlay TV to test on; which Apple
  developer account.
- **Wide room codes (2027-01-01, plugin 1.22.1):** letters differ a lot in width, so `fitCode()` in each game's `app.html` shrinks the lobby's big code when it would leave its card. Test: `plugin/tests/code-fit.mjs`.
- **TV help page (plugin 1.23.0, 2027-01-01):** groupcade.com/tv-help/ has the steps and a video for 7 ways to get the game on a TV. It is a WordPress page like Support (built-in words in `assets/legal/tv-help.html`, edited under Pages once it exists); `[gc_tv_video setup="1"]` shows `assets/video/tv/setup-1.mp4`. Linked from the footer, Support and each game's Show on TV sheet (not inside the app). If a button or screen in the videos changes, remake the videos. Test: `plugin/tests/tv-help.mjs`.
- **Playing on a phone (2027-01-01, plugin 1.23.1):** while drawing, guessing or writing a fake, touch players get `body.gfit` (no header or footer, compact cards) so the tools and buttons never need scrolling; `body.gfit.kb` is the same with the keyboard open. Scribble Squad's `fitPlay()` sizes the pad to what's left. Test: `plugin/tests/play-fit.mjs`.
