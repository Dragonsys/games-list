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
off, with the `home.title`, `home.intro`, `home.show_title` and `home.show_intro` settings. You can filter the list by engine, game, language and open sign-up; the
filters are plain GET forms, so no script is involved. Each engine has a view of its own (`/realmforge`), and so does
each game (`/realmforge/baronies`), each in its own [look](docs/LOOKS.md), which can bring its own logo and colours.
Every one of these pages shows 25 games at a time (a site can change that with `per_page`). Under the table you find
which games you are looking at, links to the other pages, and a choice of 10, 25, 50 or 100 games a page; the filters
and the page size stay with you as you move between pages. The whole list, with no paging, is available as JSON at
`/games.json`. The pages run the full width of the window, and the plain look uses the colours of the site's logo.

A game's admin can add the game at `/join?url=<game address>`, which reads the listing and shows the entry before it
adds anything. `/leave?url=<game address>` checks at once and removes the game if its listing file is gone.

A game's server can do the same by itself. It calls `POST /register` (`url=<game address>`) when its admin turns the
listing on, and the list reads the listing right away and adds the game, or refreshes its entry if it is already listed.
`POST /unregister` is the counterpart, and it removes a game only when its listing file answers 404, so nobody can take a
live game off the list. Both calls answer JSON, set no cookie, need no token and share the join page's rate limit. The
details are in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md#registering-and-unregistering-by-a-game).

The privacy page at `/privacy`, linked from every page's footer, says what the list collects from visitors and from
games, and how long it keeps it.

An hourly job reads every game. A game that answers 404 is removed, and any other failure marks it as not answering.
After 3 days of failures the game is removed too.

A game's icon is downloaded once (when the game joins, when its address changes, and in a conditional recheck about
once a week). The list cleans it into a fresh 64x64 PNG and serves it itself, so visitors' browsers never load anything
from a game's server.

The list is careful about what it reads. It accepts `https` addresses only, on the standard port, and never follows a
redirect. It refuses any host that points to a private, local or reserved address (and connects to the address it
checked), gives up after 10 seconds and ignores anything over 16 KB.

## State

Version 0.6.0 is the current release; 0.1.0 was the first. It builds the whole of format 1 of the protocol, with tests:
reading and checking a game's listing, joining and leaving, games registering and unregistering themselves, the hourly
check, the pages with their paging and the feed, the privacy policy page, and looks for RealmForge, bnt-enhanced and
Legend of the Green Dragon. The site answers only to games.dragonsys.org, and any other host name gets 403.

To install it on the cPanel server, see [docs/INSTALL.md](docs/INSTALL.md). To work on it, see
[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md), and to make a look, see [docs/LOOKS.md](docs/LOOKS.md). Releases deploy
themselves ([docs/DEPLOY.md](docs/DEPLOY.md)), and [CHANGELOG.md](CHANGELOG.md) lists what changed.

## Contributing

Bug reports and ideas are welcome as issues. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to write a good one and how
code changes are made. If you find a security problem, please report it privately, as [SECURITY.md](SECURITY.md)
explains.

## License

CC BY-NC-SA 4.0 or later; see [LICENSE](LICENSE).
