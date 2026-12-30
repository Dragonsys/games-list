# Changelog

All notable changes are listed here. Versions follow [Semantic Versioning 2.0.0](https://semver.org/).

## [0.10.0] - 2026-12-30

### Added

- The menu at the top of every page has a Wiki link, so visitors can find the games' wiki at `/wiki/`
  ([#122](https://github.com/Dragonsys/games-list/issues/122)).
- [docs/wiki/Vector.css](docs/wiki/Vector.css) keeps the wiki's theme: the list's colours for the shared pages and a
  look of its own for each game's namespace. [docs/WIKI.md](docs/WIKI.md) explains how it is put together and the
  `LocalSettings.php` lines it relies on ([#120](https://github.com/Dragonsys/games-list/issues/120)).
- `scripts/wiki_bot.php` lets the automated sessions on my PC keep their wiki pages up, each game family through one
  shared bot account. It reads and saves pages, uploads files and, where the account is allowed, deletes pages,
  signing in with a MediaWiki bot password that is read from a private file and never printed.
  [docs/WIKI.md](docs/WIKI.md) explains how to create the four bot accounts and limit each one to its own namespace.
  The deploy leaves the script out
  ([#118](https://github.com/Dragonsys/games-list/issues/118)).
- The privacy policy has a new section on the wiki at `/wiki/`. It says that the wiki is separate software, that reading
  it needs no account and loads nothing from other sites, that only approved editors have accounts and the wiki sends no
  email, which cookies signing in sets, and that edits are public, with the editor's name and time kept in each page's
  history and the IP address of each edit kept for about 90 days, which the wiki never shows
  ([#115](https://github.com/Dragonsys/games-list/issues/115)).

### Changed

- `wiki` is now a reserved engine key, so an engine cannot be listed under a name that the wiki's folder would shadow.
  The reserved keys in the docs say so too
  ([#115](https://github.com/Dragonsys/games-list/issues/115)).
- [docs/WIKI.md](docs/WIKI.md) now follows the wiki as it was installed on the site: the `mw_` table prefix, uploading
  MediaWiki's `vendor/` folder, keeping an eye on the host's 200,000-file limit, where `LocalSettings.php` goes and how
  its server and path settings must read, the settings the live wiki uses, and the namespaces in use
  ([#115](https://github.com/Dragonsys/games-list/issues/115)).


## [0.9.0] - 2026-12-29

### Added

- The site makes room for a wiki at `/wiki/`, run by MediaWiki from `public/wiki/` on the server. The deploy never
  sends, changes or removes anything in that folder, `public/.htaccess` gives the wiki short page addresses such as
  `/wiki/Main_Page`, and the new [docs/WIKI.md](docs/WIKI.md) covers setting it up, with a namespace for each game
  ([#109](https://github.com/Dragonsys/games-list/issues/109)).
- The list's tables now carry a prefix, set with the new `db.prefix` setting and `gl_` by default, so they are `gl_games`
  and `gl_rate_limits`. That lets the list share a database with other software, such as a MediaWiki that keeps its own
  tables under `wiki_`. The prefix may hold letters, digits and underscores, and an empty one keeps the old names. After
  updating, run `scripts/install.php`: it renames the tables an earlier version made, keeping every listing, and the list
  fails until it has run
  ([#108](https://github.com/Dragonsys/games-list/issues/108)).

## [0.8.0] - 2026-12-24

### Changed

- The cards on the games index now show each game's logo instead of a slice of its header picture
  ([#100](https://github.com/Dragonsys/games-list/issues/100)).
- The Glass Falcon's page now opens like the other RealmForge pages, with its title and buttons over the full-width
  picture of the falcon, and the picture keeps its shape instead of being stretched to fit
  ([#101](https://github.com/Dragonsys/games-list/issues/101)).

### Fixed

- CI no longer fails when a registry refuses to send the MariaDB image. The Tests job now starts the database itself,
  pulling the official image from Google's mirror of Docker Hub, then Amazon's, then Docker Hub, with a few tries at
  each ([#97](https://github.com/Dragonsys/games-list/issues/97)).
- On the game pages, the shared header's Games menu now opens in front of the page's own nav bar and pictures, instead
  of behind them ([#99](https://github.com/Dragonsys/games-list/issues/99)).

## [0.7.1] - 2026-12-24

### Fixed

- `/games` and a game page's address without its closing slash now redirect to `/games/` and `/games/bnt/`, not
  to `/public/games/`. The rule in `public/.htaccess` built the new address from the request after the top `.htaccess`
  had already rewritten it into `public/`. The Apache checks now test where a redirect goes, not just that it happens
  ([#92](https://github.com/Dragonsys/games-list/issues/92)).

## [0.7.0] - 2026-12-24

### Added

- The site now serves a page for each game under `/games/`, with an index of them all. The seven RealmForge worlds
  have a section of their own, and BlackNova Traders and Legend of the Green Dragon sit in a second one. A header with
  a link back to the list and a Games menu comes from one shared script, `games/header.js`. The index always shows it,
  and a game page shows it only when the visit came from the index or another game page, so a game page opened
  straight from a link or a bookmark looks just as it was made. A folder with its own `index.html` is now served as
  that page, with the slash added first, both by the `.htaccess` rules and by `public/router.php`
  ([#85](https://github.com/Dragonsys/games-list/issues/85)).
- The game pages' fonts are served by the site itself, from `public/games/fonts/` with each family's SIL Open Font
  License, so like the rest of the site they load nothing from other sites, as the privacy policy promises
  ([#88](https://github.com/Dragonsys/games-list/issues/88)).

## [0.6.0] - 2026-12-23

### Added

- The All Games page's heading can now be hidden with `home.show_title` set to `false` in `config/local.php`, the same
  way `home.show_intro` hides the introduction. Only a real `false` hides it, the engine and game pages are not
  affected, and the browser title and the privacy policy still use `home.title`. A hidden heading now keeps its space
  on every page (this also holds for a look with a logo, or with `"show_title": false`), so the games table stays the
  same distance below the menu whether or not the heading shows. It is still there for screen readers
  ([#80](https://github.com/Dragonsys/games-list/issues/80)).

## [0.5.0] - 2026-12-23

### Added

- The bnt list shows each game's round again, between Pilots and Rules, so you can see when a round started and when it
  ends without opening the game ([#75](https://github.com/Dragonsys/games-list/issues/75)).
- The heading and introduction of the All Games page are now settings. `home.title` and `home.intro` in `config/local.php`
  replace "Complete Games List" and the sentence under it, and the privacy policy uses the same title when it names the
  list. An empty, non-text or overlong value keeps the default. Setting `home.show_intro` to `false` leaves the
  introduction off the page, and the engine and game pages are not affected
  ([#71](https://github.com/Dragonsys/games-list/issues/71)).
- A look can now hide its page heading with `"show_title": false` in `look.json`, or bring it back with `true`. Without
  the setting the heading is hidden when the look has a logo, which already says what the view is, so the RealmForge,
  bnt and Legend of the Green Dragon pages no longer repeat their name under the logo. A hidden heading stays in the page
  for screen readers, and the page title is unchanged ([#72](https://github.com/Dragonsys/games-list/issues/72)).
- RealmForge's pages now show the RealmForge logo, generated by Dragonsys, in place of the Dragonsys Games logo. Any
  look can do the same with a `logo.png` or `logo.webp` in its folder. The RealmForge look itself now uses the charcoal
  and amber of the engine's admin pages ([#63](https://github.com/Dragonsys/games-list/issues/63)).
- Legend of the Green Dragon has a look of its own at `/logd`, with the game's logo, generated by Dragonsys, and its
  blue-black and gold colours ([#64](https://github.com/Dragonsys/games-list/issues/64)).
- The bnt look now carries the BlackNova Traders logo, generated by Dragonsys, and follows the game's Deep Space
  style: a deep navy ground with soft blue nebula light, a calm blue accent and upper-case column headings
  ([#65](https://github.com/Dragonsys/games-list/issues/65)).
- The list now comes a page at a time, 25 games to a page unless the `per_page` setting says otherwise. Under the
  table, a short line says which games you are looking at ("Games 26-50 of 112"), with Previous and Next links and
  numbered page links, and a small form lets you choose 10, 25, 50 or 100 games a page. The filters and the page size
  carry over from page to page, and the JSON feed still gives the whole list
  ([#59](https://github.com/Dragonsys/games-list/issues/59)).

### Changed

- The protocol that describes how a game gets listed now lives in this repository as [docs/GAME_LIST.md](docs/GAME_LIST.md),
  where it used to sit in the RealmForge repository ([#61](https://github.com/Dragonsys/games-list/issues/61)).
- The bnt-enhanced engine's look and demo games now use the slug `bnt` (the page is `/bnt` and the look is in
  `looks/bnt`). A bnt-enhanced game moves there once its listing sends `"key": "bnt"`; until then it stays under
  `/bnt-enhanced` with the plain look ([#62](https://github.com/Dragonsys/games-list/issues/62)).
- The docs and the site's own text were reworded to read more plainly. Nothing about how the list works
  has changed ([#56](https://github.com/Dragonsys/games-list/issues/56)).

### Fixed

- The site now turns away direct requests for `SECURITY.md` and `CONTRIBUTING.md` with a 403, the same way it already
  did for the README, the changelog and the license. Before, they only got a 404 because the request happened to fall
  through to `public/` ([#55](https://github.com/Dragonsys/games-list/issues/55)).

## [0.4.0] - 2026-12-21

### Changed

- The player count and the active count are now independent. A listing can send both, only one, or neither (`null`
  hides a count), and the Players column shows "42 (17 active)", "42", "17 active" or "hidden". When both are sent, the
  active count still can't be more than the player count. Every listing that was valid stays valid
  ([#48](https://github.com/Dragonsys/games-list/issues/48)).

## [0.3.1] - 2026-12-21

### Added

- `SECURITY.md` explains what is covered, which version is supported, and how to report a problem privately through the
  repository's Security tab. `CONTRIBUTING.md` explains how to write a good bug report or feature request, where a
  game's own problems belong, and how code changes are made. The README links to both
  ([#43](https://github.com/Dragonsys/games-list/issues/43)).

## [0.3.0] - 2026-12-18

### Added

- A privacy policy page at `/privacy`, linked from the footer, says what the list collects from visitors and from games
  and how long it keeps it. `privacy` is now a reserved engine key
  ([#35](https://github.com/Dragonsys/games-list/issues/35)).

### Changed

- The footer's line about cookies is gone. "Dragonsys.org" in the copyright line now links to https://dragonsys.org, and
  the version, the source link and the privacy policy link follow the copyright
  ([#35](https://github.com/Dragonsys/games-list/issues/35)).

### Fixed

- The site icon (the favicon, `favicon.ico`, the apple-touch icon and the 512, 32 and 16 px icons) no longer has white
  corners, because `scripts/make_site_art.php` now makes the picture's background outside the rounded square
  transparent ([#33](https://github.com/Dragonsys/games-list/issues/33)).
- The hourly check started over HTTP (`POST /cron/check`) now deletes the rate limit's hashed-address counts too, not
  only the command-line job. On a site that uses the curl cron they no longer pile up
  ([#38](https://github.com/Dragonsys/games-list/issues/38)).

## [0.2.0] - 2026-12-18

### Added

- A game's server can put itself on the list when its admin turns the listing on, and take itself off when the admin
  turns it off, with `POST /register` and `POST /unregister` and `url=<game address>`. The list reads the listing at
  once (with the same checks, rate limit and icon fetch as `/join`), adds the game or refreshes its entry, and answers
  JSON with a status code for each outcome (201, 200, 400, 404, 422, 429, 502 and 503). There is no cookie and no token.
  `/unregister` removes a game only when its listing file answers 404. `register` and `unregister` are now reserved
  engine keys ([#12](https://github.com/Dragonsys/games-list/issues/12)).

### Changed

- The footer is smaller, its first sentence has a line of its own, and it ends with a copyright line, "© <current
  year> Dragonsys.org" ([#25](https://github.com/Dragonsys/games-list/issues/25)).
- There is a new version of the logo, generated by Dragonsys. The page navy is now its darker navy, #000a1e, in every
  look ([#27](https://github.com/Dragonsys/games-list/issues/27)).

## [0.1.2] - 2026-12-18

### Fixed

- A release no longer sets the site back to the server's default PHP. The deploy now keeps the blocks cPanel writes
  into the live `.htaccess` files, such as the PHP version from MultiPHP Manager
  ([#18](https://github.com/Dragonsys/games-list/issues/18)).

### Changed

- docs/INSTALL.md and docs/DEPLOY.md now match the live setup. The subdomain's document root is the deploy folder itself
  (`public_html/domains/games`), and a `public/` document root is the safer alternative, in which case only
  `public/.htaccess` applies.

### Security

- The site answers only to games.dragonsys.org. Both `.htaccess` files refuse any other host name with 403, so the
  deploy folder can't be reached through the main domain, and CI checks the `.htaccess` rules on a real Apache
  ([#19](https://github.com/Dragonsys/games-list/issues/19)).

## [0.1.1] - 2026-12-18

### Fixed

- Reading a game failed with "Undefined constant CURLOPT_PROTOCOLS_STR" on servers whose libcurl is older than 7.85,
  which includes the live server. The list now uses the older protocol options when the new ones are missing
  ([#13](https://github.com/Dragonsys/games-list/issues/13)).

### Changed

- CI now tests only what the site's server runs, which is PHP 8.5 with MariaDB 10.11 (no more PHP 8.6, newer MariaDB or
  MySQL). docs/INSTALL.md lists the six database privileges the list needs
  ([#10](https://github.com/Dragonsys/games-list/issues/10)).

## [0.1.0] - 2026-12-17

### Added

- The list runs on PHP 8.5 or newer, which is what the site runs.
- CI runs on every push and pull request (syntax and tests on PHP 8.5 and 8.6, PHPStan, tests against MariaDB and MySQL,
  and SonarQube Cloud). A deploy uploads each published release to the cPanel server over SSH with rsync
  ([#1](https://github.com/Dragonsys/games-list/issues/1)).
- Each deploy is recorded as a GitHub deployment to `production` with a link to the site. It checks the site afterwards
  and writes a summary of the release, the commit, who started it and the files sent and removed
  ([#6](https://github.com/Dragonsys/games-list/issues/6)).
- The deploy leaves cPanel's `.well-known/` and `cgi-bin/` alone at any depth, so `public/` can be the document root.
  docs/INSTALL.md explains that safer setup.
- The site's icon and logo, generated by Dragonsys, come with `scripts/make_site_art.php` to write their sizes
  ([#3](https://github.com/Dragonsys/games-list/issues/3)).
- The list itself, implementing format 1 of the game list protocol
  ([#3](https://github.com/Dragonsys/games-list/issues/3)):
  - Reading and validating a game's listing: https only, the standard port, no redirect, public addresses only (with the
    connection pinned to the checked address), 10 seconds, 16 KB, and every field and limit of the format.
  - `/join` and `/leave` for game admins, with a form token and a rate limit per client.
  - The hourly check. A 404 removes a game, other failures mark it as not answering, and 3 days of failures remove it.
    It is started by `scripts/check_games.php` or by `POST /cron/check` with a key, with a time budget, the oldest read
    first, and one run at a time.
  - The pages: the whole list (headed "Complete Games List"), an engine's view and a game's view, filters by engine,
    game, language and open sign-up, and the feed at `/games.json`. Each game gets one table row under a header row of
    labels, with the description under the name. The pages run the full window width, with a centred header (the logo,
    a menu with a dash between its links, and the page name) and the logo's colours (navy, beige and green) in every
    view.
  - Looks per engine and per game (`looks/`, see `docs/LOOKS.md`), with examples for `realmforge` and `bnt-enhanced`.
  - `scripts/install.php`, `scripts/seed_demo.php`, `docs/INSTALL.md` and `docs/LOOKS.md`.
- Game icons, shown from the list's own copy ([#6](https://github.com/Dragonsys/games-list/issues/6)):
  - A game's icon is downloaded once, when the game joins and when the `icon` address in its listing changes (or the
    stored file is missing). The download follows the listing's guards (https, port 443, the game's own host, a checked
    and pinned public address, no redirect and 10 seconds) with a 64 KB limit. About weekly (`icon_recheck_days`, 7) the
    icon is requested again with its `ETag` and `Last-Modified`, so a 304 keeps it and a 200 replaces it. A failed icon
    never blocks a join or a check, and its reason is kept in the game's row.
  - The picture is opened with GD and written as a fresh 64x64 PNG with its transparency. PNG, JPEG, GIF, WebP, BMP and
    ICO are read, and anything over 1024x1024 pixels, or anything that is not a picture, is refused before decoding. It
    is kept as `storage/icons/<hash>.png` and deleted when the game leaves, answers 404 or fails for 3 days.
  - `/icon/<32 hex>.png?v=<hash>` serves it (immutable, for a year). The table shows it, 24x24, before the game's name,
    and the feed keeps `icon` and adds `icon_local`. `icon` is now a reserved engine key.
  - The PHP extension `gd` is required. `scripts/install.php` adds the new columns to an existing `games` table, so run
    it after updating, and `scripts/seed_demo.php` gives four demo games placeholder icons.

[0.10.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.10.0
[0.9.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.9.0
[0.8.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.8.0
[0.7.1]: https://github.com/Dragonsys/games-list/releases/tag/v0.7.1
[0.7.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.7.0
[0.6.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.6.0
[0.5.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.5.0
[0.4.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.4.0
[0.3.1]: https://github.com/Dragonsys/games-list/releases/tag/v0.3.1
[0.3.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.3.0
[0.2.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.2.0
[0.1.2]: https://github.com/Dragonsys/games-list/releases/tag/v0.1.2
[0.1.1]: https://github.com/Dragonsys/games-list/releases/tag/v0.1.1
[0.1.0]: https://github.com/Dragonsys/games-list/releases/tag/v0.1.0
