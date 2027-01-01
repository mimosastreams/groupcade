# Dark mode (plugin 1.20.0)

Dylan, 2027-01-01: people asked for a dark mode while they are in a game.

- **Where:** every game page on the site (setup, join, lobby, game, results; players, phone hosts and laptop
  hosts) and the whole app. The TV, Chromecast and OBS screens were navy already and don't change. The home
  page, `/host/`, account and legal pages stay light.
- **How it picks:** it follows the phone or computer until someone taps the moon/sun button in the top bar.
  Then their pick is remembered on that device (site: `gc_theme` in localStorage, app: `gc:theme`).
- **App builds from before this change** are locked to light for the "follow the phone" part (`userInterfaceStyle`
  in `app.json` is read at build time), at least on iPhone. The button works there after an app update; following
  the phone needs a new build.

## How it works

- Site: `plugin/groupcade/assets/dark.html` has the dark colors, the button and its script. `GC_Page::html()` adds
  it to each game page's `<head>`, never to TV, Chromecast or OBS pages.
- Each game's CSS uses color names, listed in its `:root`. For new styles: `--surf` for white boxes, `--ol` for
  outlines, `--hs` for hard shadows, `--ink` for text, `--on` for text on coral, gold or mint, `--fill` for indigo
  behind white text, and `--accent` for indigo text. Don't write `#fff` or `#1B1F3B` in a phone or host style.
- App: `app/src/ui/kit.tsx` has both sets of colors under the same names. `C` is swapped in place, so read it
  while drawing, never at the top of a file, and call `useTheme()` in every new screen.
- The app passes its pick to the game pages it shows (`GROUPCADE_APP.theme`, `window.groupcadeTheme()`), and the
  page's button tells the app (`{ type: 'theme' }`).
- Drawings and QR codes keep a white background on purpose.

Test: `node plugin/tests/dark-mode.mjs http://127.0.0.1:8899 [screenshot folder]`.
