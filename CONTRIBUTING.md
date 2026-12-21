# Contributing

Thank you for helping with the games list. Bug reports and ideas are welcome as
[issues](https://github.com/Dragonsys/games-list/issues). This page says how to write one that can be acted on.

**Found a security problem?** Do not open an issue. Report it privately as [SECURITY.md](SECURITY.md) explains.

## Before you open an issue

- Search the [open and closed issues](https://github.com/Dragonsys/games-list/issues?q=is%3Aissue) first. If one
  already covers it, add what you know there instead of opening another.
- Check where it belongs:
  - **A game shows the wrong name, round, language or sign-up status.** The list shows what the game's own listing
    file says (`/.well-known/game-listing.json` on the game's site) and reads it about once an hour. Ask that game's
    admin to fix the listing; the list picks it up on its next read.
  - **A problem inside a game, or with how a game sends its listing.** It belongs to that game's engine, for example
    [RealmForge](https://github.com/Dragonsys/realmforge/issues) or
    [bnt-enhanced](https://github.com/Dragonsys/bnt-enhanced/issues).
  - **The list's pages, the feed, joining, leaving, registering, the hourly check, or the looks.** That is here.
- One problem or one idea per issue. Two separate things are easier to track as two issues.

## Reporting a bug

A good bug report lets me see the problem for myself. Please give:

1. **A short, specific title.** "The engine filter shows no games for bnt-enhanced" is better than "Filter broken".
2. **Where:** the page's full address (for example `https://games.dragonsys.org/realmforge?open=1`), and the game's
   address if it is about one game.
3. **What you did,** step by step, from opening the page.
4. **What you expected** to happen.
5. **What happened instead:** the exact message or status, copied as text, and a screenshot if it is about how a
   page looks.
6. **When** it happened (with your time zone), since games are read once an hour and an entry can change.
7. **Your browser and device,** if it is about how a page looks or behaves.
8. **The version** from the page's footer.

Please leave out anything private: passwords, keys, the site's `config/local.php`, or other people's details.

## Asking for a feature

A good feature request starts from the problem, not the solution. Please give:

1. **The problem or need.** What are you trying to do, and what gets in the way today? For example: "As a player I
   want to find games that started this week, but the list has no way to show only new rounds."
2. **Who it helps:** players looking for a game, game admins, engine developers, or whoever runs the list.
3. **Your idea,** if you have one: how it might look or work. A rough sketch or an example from another site helps.
4. **Other ways** you thought of, and why you prefer yours.
5. **Anything it must not break:** the list keeps visitors' privacy (no tracking, no cookies except the one that
   protects the form for adding a game) and never loads anything from a game's server in a visitor's browser.

A change to what a game's listing file can say is a change to the listing protocol, which every engine follows.
Say so in the issue; it is decided here and in the engines together.

## Changing the code

Talk it over in an issue first, so you don't spend time on a change that cannot be merged.

- **Branches:** work on `dev`. Branch from it (`feature/...`, `fix/...`, `docs/...`), keep one commit per task, and
  open a pull request back into `dev`. Only releases go to `main`. The pull request says "Closes #n" for its issue.
- **Code:** PHP 8.5+ with `declare(strict_types=1)`, no framework and no third-party runtime dependencies. Database
  access goes through PDO with prepared statements.
- **Checks:** the tests (`php tests/run.php`) and PHPStan (`phpstan analyse`, level max) must pass, and each change
  gets tests. [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) explains the setup, the test database and the layout.
- **Changelog:** add a line under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md), with a link to the issue.
- **Docs:** update the docs your change touches, in the same pull request.

## License

Everything here is under CC BY-NC-SA 4.0 or later (see [LICENSE](LICENSE)). By sending a contribution you agree it is
your own work and that it is shared under the same license.
