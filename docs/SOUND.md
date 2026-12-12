# Sounds and reveal drama (plugin 1.16.0)

Every sound is made live in the browser with Web Audio (oscillators and noise). There are no
audio files, so nothing to license or download.

- `plugin/groupcade/assets/sfx-engine.js`: the sound kit (`GCSfx`): tick, heartbeat, 3-2-1 beeps,
  buzzer, question hit, drum roll, cymbal reveal, knocked out, fooled, truth, bling, fanfare, and more.
- `plugin/groupcade/assets/sfx.html`: added to every game page by `GC_Page::sfx()`. It watches the
  game state through `window.GCHooks` and plays the right sound. No game sends anything new.

Where sound plays: the big screen (TV page, AirPlay from the app, Chromecast, OBS overlay, a mirrored
host screen), and the host's own screen only when no TV is hooked up (app AirPlay or Cast on).
Players' phones stay quiet. Mute: speaker button in the host's top bar and in the TV's bottom-left
corner (shows on mouse move), or press M. Saved per device (`gc_sound` in localStorage).
Browsers need one tap before sound can play; OBS, Chromecast and the app's TV screen don't.

Timer: heartbeat under the last 20 s (rounds of 12 s or more), ticks for the last 10, beeps for 3-2-1,
buzzer at 0. Trivia reveal: every screen shows "And the answer is…" for `HOLD_MS` (1.8 s, in
games/trivia/assets/app.html) while the TV plays a drum roll, then the right answer slams in.
`REV_MS` in class-gc-trivia.php went from 7000 to 8800 to keep the same time on the answer.

Preview page (all sounds, sample question): https://claude.ai/artifact/54GeyswvkNNoC3xnECog5t
