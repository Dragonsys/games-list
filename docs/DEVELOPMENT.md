# Development

- **Stack:** PHP 8.4+ with `declare(strict_types=1)`, MariaDB 10.11+ or MySQL 8.4+, no framework and no third-party
  runtime dependencies. Needs the PHP extensions `pdo_mysql`, `mbstring` and `curl`. Only versions still maintained
  upstream are supported (https://endoflife.date).
- **Branches:** work on `dev`; branch from it, one commit per task, and open a pull request back into `dev`. Only
  releases go to `main`. Versions follow Semantic Versioning 2.0.0 (`src/Version.php`).

## Layout

| Folder | What is in it |
|--------|---------------|
| `public/` | The web root: `index.php` (the front controller), `assets/default.css` (the plain look), `router.php` (for `php -S`). |
| `src/` | The code, namespace `GamesList\` (PSR-4, loaded by `src/autoload.php`; no Composer). |
| `src/Net/` | Reading a game: `AddressGuard` (which addresses are allowed, DNS check), `Transport` and `CurlTransport` (the request, pinned to the checked address), `BodyBuffer` (the 16 KB limit). |
| `src/Listing/` | `ListingReader` (fetch, status, type, size, JSON) and `ListingValidator` (every field and limit of format 1). |
| `src/Data/` | `GameStore` (the `games` table), `Filter`, `RateLimiter`. |
| `src/Checker.php` | The hourly check: oldest read first, a time budget, one transaction per game, one run at a time. |
| `src/Look/` | `Looks`: finds a view's look and its files, with fallback and safe paths. |
| `src/Web/` | `App` (routes, security headers, the cron trigger), `ListController`, `JoinController`, `Layout`, `GameTable`, `FilterBar`, `Csrf`, `Html`. |
| `looks/` | The looks, see [LOOKS.md](LOOKS.md). Served only through `/look/...`. |
| `config/` | `config.php` (defaults, committed) and `local.php` (this site's settings, never committed). |
| `database/schema.sql` | The tables. `scripts/install.php` runs it. |
| `scripts/` | CLI only: `install.php`, `check_games.php` (the check job), `seed_demo.php` (demo games). |

## Running it locally

You need PHP 8.4+ with `pdo_mysql`, `mbstring` and `curl`, and a MariaDB or MySQL server. For example, with the test
server that listens on 127.0.0.1:3320 (user `root`, no password), put this in `config/local.php`:

```php
<?php
return ['db' => ['host' => '127.0.0.1', 'port' => 3320, 'name' => 'gameslist_demo', 'user' => 'root', 'pass' => '']];
```

Then:

```sh
php scripts/install.php --create      # creates the database (if the user may) and the tables
php scripts/seed_demo.php             # six demo games: four RealmForge rulesets, a bnt-enhanced game with no
                                      # "game", one not answering, hidden counts, several languages, escaping checks
php -S 127.0.0.1:8080 -t public public/router.php
```

and open http://127.0.0.1:8080. The reader stays strict (https only, real public hosts), so the demo games are put
straight into the database: nothing answers at their addresses, and the hourly check would remove them. To try joining
a game for real, point `/join?url=` at a real game that publishes a listing. On plain `http://` the form's cookie has no
`Secure` flag, so the join form works locally.

## Tests

`php tests/run.php` runs every `tests/*Test.php` (`php tests/run.php PagesTest` runs one class). Database tests need
`GL_TEST_DB_HOST`, `GL_TEST_DB_PORT`, `GL_TEST_DB_USER` and `GL_TEST_DB_PASS`; without them they are skipped (CI treats a
skipped test as a failure). They use their own database, `gameslist_test` (or `GL_TEST_DB_NAME`), which they create and
empty; the user needs the right to create it. No test makes a real network request: a fake transport and a fake DNS stand
in, and the check job takes its clock from the caller.

In WSL, against the test server on port 3320:

```sh
GL_TEST_DB_HOST=127.0.0.1 GL_TEST_DB_PORT=3320 GL_TEST_DB_USER=root GL_TEST_DB_PASS= php tests/run.php
```

**Static analysis:** `phpstan analyse` (level max, `phpstan.neon.dist`).

## Continuous integration

[.github/workflows/check.yml](../.github/workflows/check.yml) runs on every push to `main` and `dev`, every pull
request and manual runs: PHP and JSON syntax on every maintained PHP release, PHPStan, the tests against the oldest and
newest supported MariaDB and MySQL, and a SonarQube Cloud scan (organization `dragonsys`, project
`Dragonsys_games-list`, Automatic Analysis off). The scan is skipped with a notice while the `SONAR_TOKEN` secret is
missing.

Releases deploy themselves to the cPanel server: see [DEPLOY.md](DEPLOY.md).

## Decisions worth knowing

- **Icons are not shown.** A game's `icon` is kept and given in the feed, but the pages do not load it: showing it would
  tell every visitor's address to every listed game's host, and would need a content security policy that names them
  all. The pages load pictures from the list only (`img-src 'self'`), so a look's pictures work and nothing else does.
- **No script anywhere**, and no inline style: the content security policy allows only the list's own stylesheets.
- **No cookie** except the join form's token (`gl_csrf`, set only on the page that shows the form, `HttpOnly`,
  `SameSite=Strict`, path `/join`). No session is started.
- **Rate limit:** each client address (an IPv6 address counts by its /64) may start 20 reads in 10 minutes from the join and leave
  pages, and a wrong cron key counts too. A client past its limit gets 429 and no outgoing request is made. The settings
  are `rate_limit.window` and `rate_limit.max`.
- **Engine keys** that match a top-level path of the list or a folder of the app (`join`, `leave`, `look`, `looks`,
  `assets`, `cron`, `public`, `src`, `config`, `scripts`, `database`, `storage`, `tests`, `docs`) are refused, since the
  engine could not have a page.
- **Limits the protocol does not state:** an address of at most 255 characters; counts up to 1,000,000,000; a language
  tag of at most 35 characters; control characters and text-direction overrides are refused in every text field (the
  description may keep its line breaks and tabs); at most `max_games` (2000) listed games.
- **The feed** (`/games.json`) is `{"format": 1, "games": [...]}`; each entry is the stored listing plus `checked_at` and
  `answering`.

## The site's pictures

The icon and the logo (generated by Dragonsys) are in `art/`: `icon.webp` (square) and `logo.webp` (wide). After
changing one, run `php scripts/make_site_art.php` (it needs GD with WebP support) and commit what it writes:
`public/assets/icon-512.png`, `icon-180.png`, `icon-32.png`, `icon-16.png`, `public/favicon.ico`, `public/assets/logo.webp`
and `logo-2x.webp`. The deploy leaves `art/` out; a view's look can bring its own icon, which then replaces the site's.

## The site's pictures

The icon and the logo (generated by Dragonsys) are in `art/`: `icon.webp` (square) and `logo.webp` (wide). After
changing one, run `php scripts/make_site_art.php` (it needs GD with WebP support) and commit what it writes:
`public/assets/icon-512.png`, `icon-180.png`, `icon-32.png`, `icon-16.png`, `public/favicon.ico`, `public/assets/logo.webp`
and `logo-2x.webp`. The deploy leaves `art/` out; a view's look can bring its own icon, which then replaces the site's.
