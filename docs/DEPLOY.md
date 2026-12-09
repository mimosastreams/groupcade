# Putting Groupcade on groupcade.com

## The plugin

1. Build the zip: `./scripts/build-plugin.sh` (makes `dist/groupcade-<version>.zip`).
2. On groupcade.com: Plugins > Add New > Upload Plugin, pick the zip, activate.
3. Settings > Permalinks: anything except "Plain" (the pages need pretty URLs). Saving the page
   once also refreshes the rewrite rules.
4. Check:
   - https://groupcade.com/trivia/ shows the Trivia home page.
   - https://groupcade.com/tv/ shows the TV code screen.
   - https://groupcade.com/wp-json/groupcade/v1/games lists Trivia.
5. Groupcade > Analytics shows live rooms and stats; Groupcade > Settings has the switches. The Cast app ID stays empty until Chromecast is set up.

Updating: upload the new zip and pick "Replace current with uploaded". Tables update themselves.

### Deploying from GitHub (no zip picking)

`plugin/groupcade-deploy/` is a small plugin that lets the **Deploy plugin** workflow
(`.github/workflows/deploy-plugin.yml`) install plugins on groupcade.com. The workflow sends
GitHub's signed OIDC token (audience `groupcade-deploy`); the site checks the signature against
GitHub's public keys and accepts only `mimosastreams/groupcade`, so there's no password to store.
Deploys are listed at Tools > Groupcade deploy. Turn the plugin off to stop deploys.

- Run it from Actions > Deploy plugin > Run workflow (any branch; pick groupcade,
  groupcade-deploy or acf-pro), or push a commit with `[deploy]` in the message.
- `acf-pro` needs the ACF Pro license key saved as the `ACF_PRO_KEY` repository secret.

### Pressable notes

- The game pages and REST replies send `Cache-Control: no-store` and cancel Batcache, so the edge
  cache doesn't serve stale room state. If a page ever shows an old room, add `/trivia/*`, `/tv/*`
  and `/wp-json/groupcade/*` to any cache exclusions in the Pressable dashboard.
- Phones poll about once a second while a game runs (the same load as mimosa.gg/party today).
- The plugin needs MySQL's `GET_LOCK`, which Pressable has.

### Home page

From 1.1.0 the plugin serves the groupcade.com home page itself (join box, game shelf, how to
host, app links), in place of the theme's front page. Its words and pictures are edited on
Pages > Home (the page set as the front page) with Advanced Custom Fields; the field group is
registered in code (`GC_Home_Fields`), so nothing needs importing in ACF. Groupcade > Settings:

- **Use the Groupcade home page**: on by default. Turn it off to show the theme's front page again.

The **App Store link** and **Google Play link** are home page fields (Pages > Home, Host section
tab), since 1.10.0. The App Store link defaults to the live app
(https://apps.apple.com/app/groupcade/id6839890398) and shows Apple's official "Download on the App
Store" badge (`assets/brand/app-store-badge.svg`, unchanged from developer.apple.com) on the home
page and the Pick a game page. While the Google Play link is empty, the home page shows "Google
Play coming soon".

The game shelf lists every registered game (name, `blurb()`, `tags()`), then "coming soon" cards
so it always shows three. The join box sends players to `/join/CODE/`. The page is
`plugin/groupcade/assets/home.html`. `[groupcade_games]` still works on any other page.

Upgrading to 1.3.0 moves the old Settings > Groupcade home values onto the Home page (making a
Home page and setting it as the front page if there isn't one), keeps a copy in the
`gc_home_content_backup` option, and copies the trivia questions into Groupcade > Questions a few
hundred at a time. Games use the built-in question file until that copy finishes.

## Privacy, Terms and Support pages (1.12.0)

`/privacy/`, `/terms/` and `/support/` show ordinary WordPress pages (Pages > Privacy Policy,
Terms of Service, Support) in the home page's look, linked in the footer. The first run of 1.12.0
fills them from `plugin/groupcade/assets/legal/*.html`; the Privacy page only while it still holds
WordPress's sample text, so edits made in the block editor are kept. `/privacy-policy/` redirects
to `/privacy/`. In Groupcade > Settings:

- **Contact email** fills `[gc_contact_email]` (default hello@groupcade.com). Mail to it must reach you.
- **Who runs Groupcade** fills `[gc_legal_name]` (default "Mimosa Streams LLC").
- **Google Analytics Measurement ID** turns on GA4 on the website only (never in the apps or on the
  TV/Cast screens), with Google signals and ad personalization off. Events: `host_game` and
  `join_game`. `[gc_if_analytics]…[/gc_if_analytics]` on the Privacy page shows only while it's set.

The same release trashes WordPress's untouched "Sample Page" and "Hello world!", hides the
`/wp/v2/users` list and author pages from visitors, and leaves users out of the sitemap.

## Uptime check

`.github/workflows/uptime.yml` checks the home page, `/trivia/` and the games API every 10
minutes. If one fails three tries in a row it opens an issue labeled `site-down` (GitHub emails
the repo owner) and closes it when the site is back. Turn it off at Actions > Uptime check >
"..." > Disable workflow.

## Host accounts

From 1.5.0 hosts can sign in (optional) at `/account/`. Email codes work right away once the site
can send mail; Apple and Google need IDs in Groupcade > Settings. Steps: `docs/ACCOUNTS.md`.

## Redirecting gametogethr.com and game2night.com

Nothing in this repo can do this; it's hosting and DNS. What's needed:

1. In the Pressable dashboard, open the groupcade.com site > Domains and add `gametogethr.com`,
   `www.gametogethr.com`, `game2night.com` and `www.game2night.com`. Keep `groupcade.com` as the
   primary domain. Pressable sends added domains to the primary domain with a redirect; check that
   after the DNS step, and if it doesn't, use the registrar's forwarding below instead.
2. At the registrar for each domain, point DNS at Pressable using the records the Domains screen
   shows (an A record for the bare domain and a CNAME for `www`).
3. Wait for Pressable to issue the SSL certificates, then check that
   `https://gametogethr.com/trivia/K7M4QX` lands on `https://groupcade.com/trivia/K7M4QX` (the path
   should carry over so shared links keep working).

Simpler alternative if you'd rather not add them to Pressable: use the registrar's "URL forwarding"
to `https://groupcade.com` with a 301 and path forwarding on. HTTPS on the old domains then depends
on whether the registrar's forwarding supports it.

## mimosa.gg/party

Untouched. This plugin uses its own names (`groupcade`, `gc_` tables and options, `groupcade/v1`),
so even on the same WordPress it would not clash. It is meant for groupcade.com only.
