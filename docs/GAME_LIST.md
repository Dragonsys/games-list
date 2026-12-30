# The game list: how a game gets listed

The game list is a public directory of running games at **https://games.dragonsys.org**, where players can find a game
to join. Every Dragonsys game engine shares it, RealmForge and bnt-enhanced among them, and so can any other engine that
adds the feature. This page describes the protocol that every listed game follows, and it is written for the people who
add the list to an engine. All of it applies to every engine; RealmForge and bnt-enhanced appear only as examples.

The list's own code is in this repository. What its server needs (PHP, MariaDB, cPanel) is covered in
[INSTALL.md](INSTALL.md), and how to work on the code is in [DEVELOPMENT.md](DEVELOPMENT.md). The
[README](../README.md) gives the short version of what the list does.

## Contents

- [How it works](#how-it-works)
- [A game's listing](#a-games-listing)
  - [Fields](#fields)
  - [The player counts](#the-player-counts)
  - [Limits](#limits)
  - [The icon](#the-icon)
- [Registering, joining and leaving](#registering-joining-and-leaving)
  - [Registering: POST /register](#registering-post-register)
  - [Leaving: POST /unregister](#leaving-post-unregister)
  - [By hand: join and leave pages](#by-hand-join-and-leave-pages)
- [How the list checks games](#how-the-list-checks-games)
- [What players see](#what-players-see)
- [Styling a game's own page](#styling-a-games-own-page)
- [Rules for the list](#rules-for-the-list)
- [Adding the list to an engine](#adding-the-list-to-an-engine)
  - [Serving the listing file](#serving-the-listing-file)

## How it works

The list does the reading. A game only sends it one small request, carrying its own address, to say that it has arrived
or gone.

1. A game whose admin opts in publishes a small JSON file about itself at a fixed address on its own site.
2. The game tells the list where to find it with one `POST` to the list's `/register`. The list reads the file at that
   address and adds the game only if the file answers and says it is opted in. (An engine that cannot make an outgoing
   request can send the admin to the list's join page instead.)
3. The list reads every game again on a schedule, and drops any game that stops answering.
4. When the admin turns the listing off, the game tells the list with a `POST` to `/unregister`. The list removes the
   game only if the file now answers `404`.

Only a game's own site can answer at its own address, so a listing proves itself. The list trusts what it reads from the
game and never what a request claims, so the request carries nothing but the address and no game needs a key or a
password for the list. Nobody can add a game that has not opted in, change another game's entry, or remove a game that
is still opted in. It also needs no extra PHP extension in the game, because curl or PHP's own http stream wrapper is
enough.

Opting in is always the admin's choice. A game is never listed unless its admin turns the listing on, and turning it off
takes the game off the list.

## A game's listing

The game publishes its listing at:

```
<game address>/.well-known/game-listing.json
```

`<game address>` is the address players open, with no trailing slash, for example
`https://rf.dragonroost.org/.well-known/game-listing.json`. A game in a sub-folder publishes under that folder:
`https://example.org/game/.well-known/game-listing.json`.

While the admin has opted in, the game answers `200` with `Content-Type: application/json; charset=utf-8`, the listing
described below, and `Access-Control-Allow-Origin: *` so that anyone may read the feed from a browser. The list accepts
`application/json` with a UTF-8 charset or none, and refuses any other content type.

Otherwise the game answers `404` and does not say why, so an unlisted game looks like any site without the file.

The listing must not need a sign-in or a cookie, and it must answer at that address itself, because the list follows no
redirect at all, not even one on the same host. It also has to stay within 16 KB (16,384 bytes), since the list refuses
anything larger.

### Fields

```json
{
  "format": 1,
  "url": "https://rf.dragonroost.org",
  "name": "Ashen Baronies at Dragonroost",
  "description": "A fast post-apocalyptic round: 30 days, new players welcome.",
  "language": "en",
  "engine": { "key": "realmforge", "name": "RealmForge", "version": "0.5.0" },
  "game": { "key": "baronies", "name": "Ashen Baronies", "family": "empire" },
  "signup_open": true,
  "players": 42,
  "active_players": 17,
  "round": { "name": "Round 1", "starts_at": "2026-12-29T17:09:00Z", "ends_at": "2027-01-28T17:09:00Z" },
  "icon": "https://rf.dragonroost.org/favicon.png?v=3",
  "updated_at": "2026-12-17T10:00:00Z",
  "extra": { "Turns a day": "24" }
}
```

| Field | Needed | What it holds |
|-------|--------|---------------|
| `format` | yes | The version of this protocol, which is `1`. The list refuses a listing whose format it does not know. |
| `url` | yes | The game's address, the same one the file sits under: `https`, the host in lower case, no trailing slash, and no port other than 443 (at most 255 characters). The list refuses a listing whose `url` is not exactly the address it read it from. |
| `name` | yes | The game's name, 1 to 80 characters. |
| `description` | yes | The admin's short description, 1 to 500 characters of plain text (no HTML, no Markdown; line breaks are kept). |
| `language` | yes | The game's language as a language tag, such as `en` or `de-AT` (2 to 35 characters: letters, digits and dashes). |
| `engine` | yes | `key` (lower case letters, digits and dashes, 1 to 40 characters, such as `realmforge` or `bnt`, and not one of the [reserved keys](#rules-for-the-list)), `name` (the name people see, up to 80 characters) and `version` (the engine's version, `MAJOR.MINOR.PATCH`). |
| `game` | no | Which variant of the engine is being played: `key` (the same rules as the engine's, except that any key is allowed, even a reserved one) and `name` (up to 80 characters; a RealmForge ruleset, or a BNT modifier set such as `blitz`), and optionally `family` (the engine's kind of game, up to 40 characters). Leave it out when the engine has only one game, and the list will show the engine's name and use the engine's view and look. |
| `signup_open` | yes | `true` if a new player can sign up now, otherwise `false`. |
| `players` | yes | The total number of players in the game (a whole number from 0 to 1,000,000,000), or `null` if the admin hides this count. It is independent of `active_players`; see [The player counts](#the-player-counts). |
| `active_players` | yes | How many players played in the last 7 days (a whole number from 0 to 1,000,000,000), or `null` if the admin hides this count. It is independent of `players`, though when both are numbers it can never be more than `players`. |
| `round` | no | The current round: `name` (optional, up to 80 characters), `starts_at` and `ends_at` (either may be `null` or left out if not set). Leave the field out if the game has no rounds. |
| `icon` | no | The full `https` address of the game's picture, on the game's own host. See [The icon](#the-icon). |
| `updated_at` | yes | When the listing's details last changed. |
| `extra` | no | Up to 8 more facts for players, as names and values, both plain text (names 1 to 32 characters, values 1 to 100). The list shows them as they are, so an engine can describe something only it has, such as how resets work. |

Times are in UTC, written as ISO 8601 with a `Z`, such as `2027-01-28T17:09:00Z`. All text is UTF-8 plain text, which
the list escapes when it shows it and never treats as HTML. Leave out whatever is not set. The list ignores fields it
does not know, so a later format can add fields without breaking older lists.

A listing never names players or admins and never gives an email address. The player counts are the only thing it says
about players, and the admin can hide either count or both.

### The player counts

`players` (all players) and `active_players` (players who played in the last 7 days) are independent of each other, so
a game can show both, one of them, or neither. A game that gives the admin two choices ("show the number of players",
"show the number of active players") can map them straight onto the two fields.

Both keys must always be present. Leaving one out is an error and does not hide it; to hide a count, send `null`. Each
count is either `null` or a whole number from 0 to 1,000,000,000, written as a JSON integer. Text is refused, and so is
a number with a fraction such as `17.0`. When both are numbers, `active_players` may not be more than `players`; if
either side is `null` there is nothing to compare.

| `players` | `active_players` | What the list shows |
|-----------|------------------|---------------------|
| `42` | `17` | `42 (17 active)` |
| `42` | `null` | `42` |
| `null` | `17` | `17 active` |
| `null` | `null` | `hidden` |

### Limits

The list refuses a listing that breaks any of these, and it names the field. Check them in the engine, so the admin
hears about a bad value when it is saved and not from the list.

- The listing is JSON with an object at the top, no larger than 16 KB, served as `application/json`. Its `url` is the
  address it was read from (at most 255 characters).
- Text fields have no control characters or text-direction overrides, and none is blank. Only `description` may have
  line breaks (and tabs).
- Keys (`engine.key`, `game.key`) are 1 to 40 characters of lower case letters, digits and dashes, starting with a
  letter or digit.
- `engine.version` is three whole numbers separated by dots (up to 6 digits each), such as `1.2.3`. A suffix like `-dev`
  is not allowed.
- The counts are whole numbers, never negative and never more than 1,000,000,000, or `null`. When both are numbers,
  `active_players` is never more than `players`.
- Times are UTC with a `Z`. A fraction of a second is allowed and gets dropped.

### The icon

The `icon` is optional. When it is there, the list downloads it once and shows its own copy, because showing a game's
icon straight from the game's server would tell that server about every visitor to the list.

The address is a full `https` address on the game's own host, on the standard port, up to 255 characters, with no
spaces. The picture can be up to 64 KB and at most 1024 by 1024 pixels. The list reads PNG, JPEG, GIF, WebP, BMP and
ICO, and refuses SVG and anything else that is not a picture. From what it reads, it makes a new 64 by 64 PNG (a
picture that is not square is centred, and transparency is kept) and keeps nothing of the original. The icon address
must answer `200` itself, since a redirect is not followed.

The list fetches the icon when the game joins, when the `icon` address in the listing changes (or its own copy is
missing), and about once a week as a conditional request with the stored `ETag` and `Last-Modified`. If a fetch fails,
the list tries again a day later, and a failed fetch never stops a game from joining or being checked.

Put a version in the icon address (`.../favicon.png?v=3`) and change it whenever the picture changes. The list asks
again only when the address changes or the weekly recheck comes round, so without a version a new picture can take a
week to show.

## Registering, joining and leaving

An admin turns the listing on in the game, and the game then registers itself. Turning it off unregisters the game. The
list also has plain join and leave pages that the admin can use by hand.

### Registering: POST /register

```
POST https://games.dragonsys.org/register
Content-Type: application/x-www-form-urlencoded

url=https%3A%2F%2Frf.dragonroost.org
```

The body is a single form field, `url`, holding the game's address as it appears in its listing (no trailing slash).
Send it as a form body (`application/x-www-form-urlencoded`), because a JSON body is not read. There is no cookie, no
token and no key, but do send a clear user agent, such as `RealmForge/0.5.0 (+https://rf.dragonroost.org)`. The request
should come from the game's server and not from the admin's browser.

Send it when the admin turns the listing on, and again whenever the admin saves the listing's settings while it is on,
since the listing changes then. Send it **after** the game has saved the settings, so that the file the list reads
already answers. The list reads the game at once while the request waits, so allow it up to 10 seconds.

Only `POST` is answered, and a read of the address gets `405`. The answers are JSON with `Cache-Control: no-store`. Do
not follow a redirect, and use `https`, although an engine may allow plain `http` for a test list on the same computer.

The list counts each request against the same limit as its join page.

| When | HTTP | Body |
|------|------|------|
| The game is new on the list | `201` | `{"ok":true,"status":"added","name":"Ashen Baronies at Dragonroost"}` |
| The game was listed; its entry is refreshed | `200` | `{"ok":true,"status":"updated","name":"..."}` |
| The address is missing or not one the list reads (not `https`, a port other than 443, a query or fragment, sign-in details, a path with characters other than letters, digits and `. _ ~ -`, longer than 255 characters, not an address at all) | `400` | `{"ok":false,"error":"<plain reason>"}` |
| The game's listing answers `404` (the admin has not opted in, or the file is not served) | `404` | `{"ok":false,"error":"..."}` |
| The listing came but is not valid (not JSON, over 16 KB, not served as `application/json`, a field missing or wrong, a `url` that is not the game's address) | `422` | `{"ok":false,"error":"..."}` |
| Too many requests from this address | `429` | `{"ok":false,"error":"..."}` |
| The game could not be read (no answer, a refused connection, a redirect, any status other than `200` and `404`, or a host that does not resolve to a public address) | `502` | `{"ok":false,"error":"..."}` |
| The list is full and the game is new (a listed game can still be refreshed) | `503` | `{"ok":false,"error":"..."}` |

`name` is the game's name from its listing. `error` is a plain sentence for the admin, and it can name a field of the
listing. It comes from outside the game, so show it as escaped text.

The list reads the listing at `<game address>/.well-known/game-listing.json` exactly as it does every hour (see
[How the list checks games](#how-the-list-checks-games)), checks every field, and adds or refreshes the entry with what
it read. It fetches the icon once. Nothing in the request except the address is used.

This is safe because the list trusts only what it reads from the game's own address. A request for an address whose
listing is missing or invalid adds nothing, and a request for someone else's game can only make the list read what that
game already publishes, so the entry is the one the game itself gave. The list limits how many requests one address may
make, and it reads only public `https` hosts, so it cannot be used to reach private addresses. Neither request needs or
sets a cookie.

### Leaving: POST /unregister

```
POST https://games.dragonsys.org/unregister
Content-Type: application/x-www-form-urlencoded

url=https%3A%2F%2Frf.dragonroost.org
```

Send it when the admin turns the listing off, and only after the game has saved the setting, so that the listing already
answers `404`. The list reads the game's listing at once and removes the game **only if the listing now answers `404`**.
That means only the game itself can take itself off the list, and a request for a game that is still opted in removes
nothing.

| When | HTTP | Body |
|------|------|------|
| The game was listed and its listing answers `404`: it and its icon are removed | `200` | `{"ok":true,"status":"removed"}` |
| The game still publishes a valid listing: it stays and its entry is refreshed | `200` | `{"ok":true,"status":"still-listed"}` |
| The game was not on the list (the list reads nothing) | `200` | `{"ok":true,"status":"not-listed"}` |
| Not an address the list can read | `400` | `{"ok":false,"error":"..."}` |
| Too many requests | `429` | `{"ok":false,"error":"..."}` |
| The listing could not be read or is not valid: the game stays, and the hourly check decides later | `502` | `{"ok":false,"error":"..."}` |

A failed or missing unregister is no problem. With the listing off, the file answers `404`, so the list removes the game
itself at its next check.

### By hand: join and leave pages

An engine that cannot make an outgoing request keeps the manual way. Its admin page has a "Join the game list" link to:

```
https://games.dragonsys.org/join?url=<game address, URL-encoded>
```

The join page reads the listing at that address. If the file answers and is valid, the list shows the admin the entry as
players will see it, with a button to add it. If not, it says what is wrong, such as a missing file, a missing field or
the wrong `url`. The link is plain navigation and the game sends nothing to the list itself, so no setting, header or
extension has to change on the game's side. It also refreshes an entry that is already there.

To leave, the admin turns the listing off so that the file answers `404`, and the list drops the game at its next check.
The admin page can also link to `https://games.dragonsys.org/leave?url=<game address>`, where the list checks at once
and removes the game if the file is gone.

To change details, change them in the game. The list picks them up at its next check, and nothing has to be resent.

## How the list checks games

The list reads every listed game about once an hour, using the user agent `GameList/1 (+https://games.dragonsys.org)`.
Registering, joining and leaving read the game the same way, at once. A read succeeds when the file answers `200` with a
valid listing whose `url` matches, and the time of the last successful read is shown as "last checked".

A game that answers `404` is removed at once, since its admin has opted out. A game that fails in any other way (no
answer, an error, a broken listing) stays listed but is marked as not answering, and it is removed after 3 days of
failures. To come back, the game registers again (or the admin joins again).

The list follows no redirects, and reads give up after 10 seconds.

## What players see

- **https://games.dragonsys.org** is the "Complete Games List". Every listed game is one row of a table, with the newest
  round first (a game with no round start counts from when it joined), and there are filters for engine, game, language
  and whether sign-up is open. The filters are plain GET forms, and these pages use no script. Whoever runs the list can
  change this page's heading and the sentence under it, hide the heading (it keeps its space), or leave the sentence off
  (the `home.title`, `home.intro`, `home.show_title` and `home.show_intro` settings); the engine and game pages take
  theirs from their look.
- **https://games.dragonsys.org/<engine key>** shows the same for one engine (for example `/realmforge`), in that
  engine's own look (see [Styling a game's own page](#styling-a-games-own-page)).
- **https://games.dragonsys.org/<engine key>/<game key>** shows the listings of one game within an engine (for example
  `/realmforge/baronies`), in that game's own look if it has one and the engine's otherwise. Only listings that give a
  `game` appear in these views.
- **https://games.dragonsys.org/games.json** is the whole list as JSON, `{"format": 1, "games": [...]}`, and it takes the
  same filters as query parameters. It is never paged. Each entry is the game's listing as last read, plus `checked_at`
  (the last successful read), `answering` (`true` or `false`) and, when the list holds a copy of the game's icon,
  `icon_local` (the list's own path to it; `icon` stays the game's address).

- **https://games.dragonsys.org/games/** is an index of the Dragonsys games themselves, with a page for each one (for
  example `/games/bnt/`). These are ready-made pages that describe the games, not entries of the list, and nothing in a
  listing changes them. A header with a link back to the list and a menu of the games shows on the index, and on a game
  page only when the reader came from the index or from another game page.
- **https://games.dragonsys.org/wiki/** is the wiki for all the games, with a namespace for each, and the menu at the
  top of every page links to it. It is separate from the list and from the protocol: no listing changes it, and it is
  not described here (see [WIKI.md](WIKI.md)).

Each listed game can link to the list, either to the whole list or to its own engine's view.

The three pages show their table a page at a time, 25 games to a page unless the list's `per_page` setting says
otherwise. Under the table, a line says which games you are looking at ("Games 26-50 of 112"), with Previous and Next
links, numbered page links, and a small form to choose 10, 25, 50 or 100 games a page. In the address, `page` picks the
page and `per_page` the size. The filters and the page size carry over as a reader moves from page to page. All of this
appears only when the list has more games than the smallest page size.

The table has one row per game. The columns are the game (its name as a link, with the icon before it, the description
under it in small text, and a "not answering" mark when it fails), the engine and game with the engine's version,
whether sign-up is open, the players, the round (its name, start and end), the language, when it was last checked, and
the game's own `extra` facts. A look can reorder, relabel or drop columns.

The players column shows each count the game sends and nothing for a count it hides. That means `42 (17 active)` when it
sends both, `42` with only `players`, `17 active` with only `active_players`, and `hidden` when it sends neither.

## Styling a game's own page

This section is for engine and game builders. Each engine's view, and each game's view within it, can look like the game
it is for. The looks belong to the list and not to the games. They are files in this repository's `looks/` folder,
chosen by whoever runs the list, so a listed game can never change how the list looks, and nothing in a game's listing
styles anything. Adding a look means opening a pull request here. The full reference is [LOOKS.md](LOOKS.md), and this
section covers what you need to get started.

A look goes in a folder inside `looks/`, named by the keys from the listing:

```
looks/<engine key>/                  the engine's view      /realmforge
looks/<engine key>/<game key>/       one game's view        /realmforge/baronies
```

Every file in it is optional.

| File | What it does |
|------|--------------|
| `look.json` | The view's `title` (up to 80 characters), a short `intro` (up to 1000 characters of plain text, escaped), `show_title` (`true` or `false`: whether the heading shows) and the `columns`: the table's columns in order, each with a `key` and a `label` (the header text, up to 40 characters). Over 16 KB, it is ignored. |
| `style.css` | The view's stylesheet. It loads after the list's own, so it only has to change what differs. |
| `header.png` (or `.jpg`, `.webp`) | A picture across the top of the view. |
| `background.png` (or `.jpg`, `.webp`) | A picture behind the page, which `style.css` uses. |
| `icon.png` | The view's icon, in the browser tab and beside the title. |
| `logo.png` (or `.webp`) | The view's logo, which replaces the list's own at the top of the page. A view with a logo hides its heading unless `show_title` is `true`. |

```json
{
  "title": "Ashen Baronies",
  "intro": "A post-apocalyptic round of baronies. New players welcome.",
  "columns": [
    { "key": "name", "label": "Game" },
    { "key": "signup", "label": "Sign-up" },
    { "key": "players", "label": "Barons" },
    { "key": "round", "label": "Round" }
  ]
}
```

The column keys are `name`, `description`, `game`, `signup`, `players`, `round`, `language`, `checked` and `extra`. A
column left out is not shown, and with no `columns` at all, every column shows. The description sits under the game's
name.

**Colours.** The list's look is built on custom properties, so `style.css` can recolour a whole view by setting a few of
them:

| Property | What it colours |
|----------|-----------------|
| `--bg` | The page background |
| `--panel` | The filter bar and other panels |
| `--line` | Lines between rows |
| `--row-alt` | Every other row of the table |
| `--text` | Body text |
| `--muted` | Secondary text |
| `--star` | Headings |
| `--accent` | Links, the buttons and the focus ring |
| `--accent-hover` | A link or button under the pointer |

```css
:root {
    --bg: #000a1e;
    --panel: #091d4c;
    --accent: #e0a526;
    --accent-hover: #f3c964;
}
h1, .game-link { font-family: Georgia, serif; }
```

[LOOKS.md](LOOKS.md) lists more properties (for the "Open" and "Closed" pills, the "not answering" badge and form
borders) along with the markup's class names. Unless the look brings a logo of its own, keep the page background at
`#000a1e` so the view sits well with the list's logo. Either way, keep every text and background pair at a contrast
ratio of at least 4.5:1 (3:1 for large text).

**Pictures.** Refer to them from `style.css` with a path relative to the look's folder:

```css
body { background: var(--bg) url("background.webp") center top / cover fixed; }
```

Whoever adds the look generates or supplies the pictures, and the list's code makes none. The page allows pictures and
stylesheets from the list's own site only, so a look cannot load anything from another site, and a look holds no
script. The list serves the files from `/look/<engine key>/<file>` and `/look/<engine key>/<game key>/<file>`, and
nothing else in the folder is served.

**Fallback.** A game's look falls back to its engine's for anything it leaves out, field by field. Its own `title`,
`intro`, `show_title` and `columns` win, then the engine's, then the list's plain defaults. The stylesheets stack in the
same way: the plain look first, then the engine's `style.css`, then the game's, so a game's `style.css` only changes
what differs from its engine's. A header picture, an icon and a logo come from the game's folder if it has one and from
the engine's otherwise. A view with no look folder uses the plain look. A `look.json` that is not valid is ignored, and a column with
an unknown key is left out.

**Trying it.** Run the list locally, as [DEVELOPMENT.md](DEVELOPMENT.md) explains. Set up the database, run
`php scripts/seed_demo.php` (seven demo games: four RealmForge rulesets, two bnt-enhanced games and a Legend of the
Green Dragon one; add `--many` for 60 more, enough to try the page links), then start
`php -S 127.0.0.1:8080 -t public public/router.php` and open `http://127.0.0.1:8080/realmforge/baronies`. Edit the files
and reload.

**Shipping it.** A look ships with the list's next release, so open a pull request here and the release deploys it. A
game's admin does nothing.

## Rules for the list

These rules are for the list's own code. They are here so that engine builders know what the list will accept.

The list reads `https` addresses only, on the standard port, and refuses an address that points to a private, local or
reserved network address. It never follows a redirect, connects to the address it checked, gives up after 10 seconds,
and refuses a listing over 16 KB (an icon over 64 KB). It accepts one game per address, so two different addresses are
two games, even on one host.

It stores only what the listing gives, its own 64 by 64 copy of the icon, and the state of the last reads, and it keeps
no history beyond the last good read. It shows every text field escaped and links only to the game's own `url`. Because
a game's icon is shown from the list's own copy, visitors' browsers never load anything from a game's server.

Each client address (an IPv6 address counts by its /64) may start 20 reads in every 10-minute window from the join,
leave, register and unregister requests, counting one use for each request whatever the answer. Past that it gets `429`
and the list makes no outgoing request. The list holds at most 2000 games. These numbers are settings of the list
(`rate_limit` and `max_games` in `config/config.php`).

The engine keys `join`, `leave`, `register`, `unregister`, `privacy`, `look`, `looks`, `assets`, `cron`, `icon`,
`public`, `src`, `config`, `scripts`, `database`, `storage`, `tests`, `docs` and `wiki` are reserved. An engine cannot
use one, since it could not then have a page of its own, and the list refuses a listing that does.

## Adding the list to an engine

Here is what an engine needs, in any language:

1. **An opt-in in its admin**, off by default. The admin turns the listing on or off, writes the description, and
   chooses which player counts to show: the total (`players`), the active count (`active_players`), both, or neither.
   The two are separate choices (two switches, or one choice with four values), and a count the admin hides goes out as
   `null`.
2. **The listing file** at `/.well-known/game-listing.json`, built from the game's live state on each request (or
   cached for a few minutes), and answering `404` while the listing is off.
3. **Self-registration**, which is the recommended way.
   - When the admin turns the listing on, and when the admin saves its settings while it is on, `POST` the game's
     address to the list's `/register` ([the request](#registering-post-register)), after the settings are saved.
   - When the admin turns it off, `POST` to `/unregister`, again after the save.
   - Use the game's public address (a setting for it; RealmForge calls it `app.url`) and not whatever address the
     admin's request came in on.
   - Make the request from the server, over `https` only, with no redirects, a timeout of 10 seconds and a clear user
     agent (`<Engine>/<version> (+<game address>)`). Use curl if it is loaded, and otherwise PHP's http stream wrapper,
     behind a small interface so that tests can fake it. Stick to curl options that old libcurl versions have, since a
     server's libcurl may be older than 7.85.
   - Keep the last result (when it happened, whether it worked, and the list's `status` or `error`) and show it on the
     admin page, for example "Listed on games.dragonsys.org (added 2026-12-18 05:10 UTC)", "The list refused it:
     <reason>" or "Could not reach the list: <reason>". Escape the list's text.
   - **Never let a failed request block saving the settings.** The listing is saved either way, and the result shows
     what the list said.
   - Add a **Register again** button (a POST with the admin's form token, like any admin form) that tries again.
   - Without a public address, send nothing and show why.
4. **Join and leave links, the manual way**, for an engine that cannot make the requests above: a "Join the game list"
   link to the join page with the game's address, and a "Leave" link. Engines that register themselves can keep them
   as a fallback.
5. **Optionally**, a link for players to the list (or to its view for the engine).
6. **The list's address as a setting**, defaulting to `https://games.dragonsys.org`, so that a test install can point at
   a test list.
7. **A version in the icon address**, if the listing has an `icon`, changed whenever the picture changes
   ([The icon](#the-icon)).

Pick an engine `key` that no other engine uses and that is not reserved, and keep it the same for good, because the list
groups games by it. To give the engine's page on the list its own look, see
[Styling a game's own page](#styling-a-games-own-page).

### Serving the listing file

The game's PHP has to build the listing on each request, since it answers `404` while the listing is off. But
`/.well-known/` starts with a dot and is shared with other tools, so the web server needs to send just that one address
to PHP.

Leave the rest of `/.well-known/` alone. cPanel and other hosts use `/.well-known/acme-challenge/` to renew HTTPS
certificates, so route only `/.well-known/game-listing.json` and never the whole folder.

Watch out for rules that block dot-paths. Many `.htaccess` files and server configs refuse every path with a part
starting with a dot (a rule such as `RewriteRule (^|/)\. - [F]`, or nginx's `location ~ /\.`). The listing rule must
come before such a rule, or the rule must make an exception for `.well-known`.

Don't put a real file there. A static `game-listing.json` would be served even while the listing is off.

Answer the request without starting a session. The list reads the file while the admin's own request, the one that
registers the game, is still waiting. A listing that waited on the admin's session would wait until the register
request timed out.

**Apache (`.htaccess`), a game with a front controller** (every request that is not a file goes to `index.php`, as in
RealmForge): there is nothing to add, as long as no rule blocks dot-paths first. The game's router then answers the
address.

**Apache, a game with one PHP file per page** (as in BNT): send the address to a small script, near the top of the
`.htaccess` in the game's folder:

```apache
RewriteEngine On
RewriteRule ^\.well-known/game-listing\.json$ game_listing.php [L]
```

`game_listing.php` builds the listing, sends the headers described in [A game's listing](#a-games-listing), and answers
`404` while the listing is off. For a game in a sub-folder, the rule goes in that folder's `.htaccess`, so it matches
`<folder>/.well-known/game-listing.json`.

**nginx:**

```nginx
location = /.well-known/game-listing.json {
    rewrite ^ /game_listing.php last;
}
```

**To check it,** turn the listing off and run `curl -i https://<game>/.well-known/game-listing.json`. It should give
`404` from the game itself (not the host's error page, and no `403`). Turn the listing on and it should give `200` and
the JSON. Then make sure `/.well-known/acme-challenge/` still works, or the next certificate renewal fails. Finally,
try the whole thing: `curl -i -d url=https://<game> https://games.dragonsys.org/register` should answer `201` or `200`
with `"ok":true`.
