# Games list

The shared list of running Dragonsys games, at **https://games.dragonsys.org**, so players can find a game to join.
Every Dragonsys game engine can list its games here: RealmForge, bnt-enhanced, and any engine that adds it later.

The list reads each game instead of trusting what games send: a game whose admin opts in publishes
`/.well-known/game-listing.json`, and the list reads it about once an hour. A game can also tell the list to read it
now (`POST /register`) when its admin turns the listing on, and to drop it (`POST /unregister`) when the admin turns it off. The protocol is in RealmForge's
[docs/GAME_LIST.md](https://github.com/Dragonsys/realmforge/blob/dev/docs/GAME_LIST.md) until it moves here.

## What it does

- **Pages:** the "Complete Games List" on the home page, one table row for each game, newest round first, with filters
  by engine, game, language and open sign-up (plain GET forms, no script); a view per engine (`/realmforge`) and per
  game (`/realmforge/baronies`), each in its own [look](docs/LOOKS.md); and the whole list as JSON at `/games.json`.
  The pages use the colours of the site's logo and run the full width of the window.
- **Joining and leaving:** `/join?url=<game address>` reads the game's listing and shows the entry before it adds it;
  `/leave?url=<game address>` checks at once and removes the game if its listing file is gone.
- **Registering by itself:** a game's server calls `POST /register` (`url=<game address>`) when its admin turns the
  listing on, and the list reads the listing at once and adds the game, or refreshes its entry if it is listed.
  `POST /unregister` is its counterpart: it removes the game only when its listing file answers 404, so nobody can take
  a live game off. Both answer JSON, set no cookie and need no token, and share the join page's rate limit. See
  [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md#registering-and-unregistering-by-a-game).
- **Privacy:** `/privacy`, linked from every page's footer, says what the list collects from visitors and from games
  and how long it keeps it.
- **Checking:** an hourly job reads every game. A game that answers 404 is removed; any other failure marks it as not
  answering, and 3 days of failures remove it.
- **Icons:** a game's icon is downloaded once (when it joins, when its address changes, and a conditional recheck about
  weekly), cleaned into a fresh 64x64 PNG and served from the list, so visitors' browsers never load anything from a
  game's server.
- **Safe reading:** the list reads `https` addresses only, on the standard port, never follows a redirect, refuses any
  host that points to a private, local or reserved address (and connects to the address it checked), gives up after 10
  seconds and ignores anything over 16 KB.

## State

Version 0.3.0 is the current release (0.1.0 was the first). It builds the whole of format 1 of the protocol, with tests: reading and checking
a game's listing, joining and leaving, games registering and unregistering themselves, the hourly check, the pages and the feed, the privacy policy page, and looks for RealmForge and
bnt-enhanced. The site answers only to games.dragonsys.org: any other host name gets 403. Installing it on the cPanel
server is in [docs/INSTALL.md](docs/INSTALL.md); working on it is in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md); making a look is in [docs/LOOKS.md](docs/LOOKS.md); releases deploy
themselves, see [docs/DEPLOY.md](docs/DEPLOY.md); what changed is in [CHANGELOG.md](CHANGELOG.md).

## Contributing

Bug reports and ideas are welcome as issues; [CONTRIBUTING.md](CONTRIBUTING.md) says how to write a good one and
how code changes are made. Please report a security problem privately, as [SECURITY.md](SECURITY.md) explains.

## License

CC BY-NC-SA 4.0 or later; see [LICENSE](LICENSE).
