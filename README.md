# Games list

The shared list of running Dragonsys games, at **https://games.dragonsys.org**, so players can find a game to join.
Every Dragonsys game engine can list its games here: RealmForge, bnt-enhanced, and any engine that adds it later.

The list reads each game instead of games sending to it: a game whose admin opts in publishes
`/.well-known/game-listing.json`, and the list reads it about once an hour. The protocol is in RealmForge's
[docs/GAME_LIST.md](https://github.com/Dragonsys/realmforge/blob/dev/docs/GAME_LIST.md) until it moves here.

## What it does

- **Pages:** every listed game, newest round first, with filters by engine, game, language and open sign-up (plain GET
  forms, no script); a view per engine (`/realmforge`) and per game (`/realmforge/baronies`), each in its own
  [look](docs/LOOKS.md); and the whole list as JSON at `/games.json`.
- **Joining and leaving:** `/join?url=<game address>` reads the game's listing and shows the entry before it adds it;
  `/leave?url=<game address>` checks at once and removes the game if its listing file is gone.
- **Checking:** an hourly job reads every game. A game that answers 404 is removed; any other failure marks it as not
  answering, and 3 days of failures remove it.
- **Icons:** a game's icon is downloaded once (when it joins, when its address changes, and a conditional recheck about
  weekly), cleaned into a fresh 64x64 PNG and served from the list, so visitors' browsers never load anything from a
  game's server.
- **Safe reading:** the list reads `https` addresses only, on the standard port, never follows a redirect, refuses any
  host that points to a private, local or reserved address (and connects to the address it checked), gives up after 10
  seconds and ignores anything over 16 KB.

## State

Version 0.1.0 is in development: the protocol (format 1) is built, with tests. Installing it on the cPanel server is in
[docs/INSTALL.md](docs/INSTALL.md); working on it is in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md); making a look is in
[docs/LOOKS.md](docs/LOOKS.md); releases deploy themselves, see [docs/DEPLOY.md](docs/DEPLOY.md).

## License

CC BY-NC-SA 4.0 or later; see [LICENSE](LICENSE).
