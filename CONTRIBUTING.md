# Contributing

Thank you for helping with the games list. Bug reports and ideas are welcome as
[issues](https://github.com/Dragonsys/games-list/issues). This page explains how to write one I can act on.

If you have found a security problem, please don't open an issue. Report it privately, as [SECURITY.md](SECURITY.md)
explains.

## Before you open an issue

Search the [open and closed issues](https://github.com/Dragonsys/games-list/issues?q=is%3Aissue) first. If one already
covers your problem, add what you know there instead of opening another. Then check that it belongs here:

- If a game shows the wrong name, round, language or sign-up status, the cause is usually that game's own listing file
  (`/.well-known/game-listing.json` on the game's site). The list shows what the file says and reads it about once an
  hour, so ask that game's admin to fix the listing and the list will pick it up on its next read.
- A problem inside a game, or in how a game sends its listing, belongs to that game's engine, for example
  [RealmForge](https://github.com/Dragonsys/realmforge/issues) or
  [bnt-enhanced](https://github.com/Dragonsys/bnt-enhanced/issues).
- Anything about the list's pages, the game pages under `/games/`, the feed, joining, leaving, registering, the hourly
  check or the looks belongs here.
- A problem in the wiki at `/wiki/` itself belongs to [MediaWiki](https://www.mediawiki.org/). How the list
  serves it (the addresses, the deploy leaving it alone), its theme and the bot tool for its pages belongs here.

Please keep to one problem or one idea per issue. Two separate things are easier to track as two issues.

## Reporting a bug

A good bug report lets me see the problem for myself. It helps to include:

1. A short, specific title. "The engine filter shows no games for bnt-enhanced" says more than "Filter broken".
2. Where it happened: the page's full address (for example `https://games.dragonsys.org/realmforge?open=1`), and the
   game's address too if the problem is about one game.
3. What you did, step by step, starting from opening the page.
4. What you expected to happen.
5. What happened instead, with the exact message or status copied as text, and a screenshot if the problem is about how
   a page looks.
6. When it happened, with your time zone, since games are read once an hour and an entry can change.
7. Your browser and device, if the problem is about how a page looks or behaves.
8. The version shown in the page's footer.

Please leave out anything private, such as passwords, keys, the site's `config/local.php` or other people's details.

## Asking for a feature

A good feature request starts from the problem rather than the solution. It helps to include:

1. The problem or need: what you are trying to do, and what gets in the way today. For example, "As a player I want to
   find games that started this week, but the list has no way to show only new rounds."
2. Who it helps, whether that is players looking for a game, game admins, engine developers or whoever runs the list.
3. Your idea, if you have one, and how it might look or work. A rough sketch or an example from another site helps.
4. Other ways you thought of, and why you prefer yours.
5. Anything it must not break. The list keeps visitors' privacy (no tracking, and no cookies except the one that
   protects the form for adding a game) and never loads anything from a game's server in a visitor's browser. The wiki
   at `/wiki/` is separate software with sign-in cookies of its own for its editors, and the privacy policy covers
   them, but the list itself sets no other cookie.

Changing what a game's listing file can say means changing the listing protocol, which every engine follows (it is described in
[docs/GAME_LIST.md](docs/GAME_LIST.md)). If that is what you have in mind, say so in the issue, because it is decided here
and in the engines together.

## Changing the code

Please talk it over in an issue first, so you don't spend time on a change that can't be merged.

Work happens on `dev`. Branch from it (`feature/...`, `fix/...` or `docs/...`), keep to one commit per task, and open a
pull request back into `dev`; only releases go to `main`. The pull request says "Closes #n" for its issue.

The code is PHP 8.5+ with `declare(strict_types=1)`, with no framework and no third-party runtime dependencies, and
database access goes through PDO with prepared statements. The tests (`php tests/run.php`) and PHPStan
(`phpstan analyse`, level max) must pass, and each change gets tests of its own.
[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) explains the setup, the test database and the layout.

Please add a line under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md)
(add that heading at the top if the last release left it out), with a link to the issue, and update any docs your
change touches in the same pull request.

## License

Everything here is under CC BY-NC-SA 4.0 or later (see [LICENSE](LICENSE)). By sending a contribution you confirm that
it is your own work and that it is shared under the same license.
