# Games list

The shared list of running Dragonsys games lives at **https://games.dragonsys.org**, so players can find a game to join.
Every Dragonsys game engine can list its games here: RealmForge, bnt-enhanced, and any engine that adds the feature later.

The list reads each game instead of trusting what games send it. A game whose admin opts in publishes
`/.well-known/game-listing.json`, and the list reads that file about once an hour. A game can also tell the list to read
it right away (`POST /register`) when its admin turns the listing on, and to drop it (`POST /unregister`) when the admin
turns it off. The protocol is described in [docs/GAME_LIST.md](docs/GAME_LIST.md).

## What it does

The home page shows the "Complete Games List", with one table row for each game and the newest round first. Whoever runs
the list can change that heading and the sentence under it, hide the heading (its space stays), or leave the sentence
off, with the `home.title`, `home.intro`, `home.show_title` and `home.show_intro` settings. You can filter the list by
engine, game, language and open sign-up; the filters are plain GET forms, so no script is involved. Each engine has a
view of its own (`/realmforge`), and so does each game (`/realmforge/baronies`), each in its own
[look](docs/LOOKS.md), which can bring its own logo and colours. Every one of these pages shows 25 games at a time (a
site can change that with `per_page`). Under the table you find which games you are looking at, links to the other
pages, and a choice of 10, 25, 50 or 100 games a page; the filters
and the page size stay with you as you move between pages. The whole list, with no paging, is available as JSON at
`/games.json`. The pages run the full width of the window, and the plain look uses the colours of the site's logo.

A game's admin can add the game at `/join?url=<game address>`, which reads the listing and shows the entry before it
adds anything. `/leave?url=<game address>` checks at once and removes the game if its listing file is gone.

A game's server can do the same by itself. It calls `POST /register` (`url=<game address>`) when its admin turns the
listing on, and the list reads the listing right away and adds the game, or refreshes its entry if it is already listed.
`POST /unregister` is the counterpart, and it removes a game only when its listing file answers 404, so nobody can take a
live game off the list. Both calls answer JSON, set no cookie, need no token and share the join page's rate limit. The
details are in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md#registering-and-unregistering-by-a-game).

Besides the list, the site serves a small set of ready-made pages for the games themselves, at `/games/`. There is an
index of every game there, with a logo card for each one, the seven RealmForge worlds in one section and BlackNova
Traders and Legend of the Green Dragon in another, and a page for each game below it (`/games/bnt/`, for example). They
are plain files in `public/games/`, with no database behind them. One script, `games/header.js`, puts a header with a
link back to the list and a Games menu on them: the index always shows it, and a game page shows it only when you came
from the index or from another game page, so a page opened straight from a link looks just as it was made. A folder that
holds an `index.html` is served as that page, and the address without its closing slash is sent on to the one with it.

The site also has a wiki at `/wiki/`, one for all the games with a namespace for each engine, and the menu at the top of
every page links to it. It runs on MediaWiki, which lives in `public/wiki/` on the server and is not part of this
repository. The deploy leaves that folder alone. [docs/WIKI.md](docs/WIKI.md) explains how the wiki is set up, how its
theme (kept in `docs/wiki/Vector.css`) follows the list's looks, and how the sessions on my PC keep its pages up through
bot accounts and `scripts/wiki_bot.php`.

The privacy page at `/privacy`, linked from every page's footer, says what the list collects from visitors and from
games, and how long it keeps it. It has a section on the wiki as well, since the wiki is separate software with sign-in
cookies of its own for its editors.

An hourly job reads every game. A game that answers 404 is removed, and any other failure marks it as not answering.
After 3 days of failures the game is removed too.

A game's icon is downloaded once (when the game joins, when its address changes, and in a conditional recheck about
once a week). The list cleans it into a fresh 64x64 PNG and serves it itself, so visitors' browsers never load anything
from a game's server.

The list is careful about what it reads. It accepts `https` addresses only, on the standard port, and never follows a
redirect. It refuses any host that points to a private, local or reserved address (and connects to the address it
checked), gives up after 10 seconds and ignores anything over 16 KB.

## State

Version 0.10.0 is the current release; 0.1.0 was the first. It builds the whole of format 1 of the protocol, with tests:
reading and checking a game's listing, joining and leaving, games registering and unregistering themselves, the hourly
check, the pages with their paging and the feed, the privacy policy page, the static game pages at `/games/`, and
looks for RealmForge, bnt-enhanced and Legend of the Green Dragon. Around it sits the shared MediaWiki at `/wiki/`,
which runs on the server and is not part of this repository. This release adds the wiki's theme, the bot tool for its
pages, the privacy policy's section on it and a Wiki link in the menu. The site answers only to games.dragonsys.org,
and any other host name gets 403.

The list keeps its tables under a prefix, `gl_` unless the `db.prefix` setting says otherwise, so it can share a
database with other software such as the wiki. Updating from 0.8.0 or earlier renames the old tables when you run
`scripts/install.php`.

To install it on the cPanel server, see [docs/INSTALL.md](docs/INSTALL.md). To work on it, see
[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md), and to make a look, see [docs/LOOKS.md](docs/LOOKS.md). Releases deploy
themselves ([docs/DEPLOY.md](docs/DEPLOY.md)), and [CHANGELOG.md](CHANGELOG.md) lists what changed.

## Contributing

Bug reports and ideas are welcome as issues. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to write a good one and how
code changes are made. If you find a security problem, please report it privately, as [SECURITY.md](SECURITY.md)
explains.

## License

CC BY-NC-SA 4.0 or later; see [LICENSE](LICENSE). The fonts in `public/games/fonts/` keep their own SIL Open Font
License 1.1, with each family's licence file beside it.
