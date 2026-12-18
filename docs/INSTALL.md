# Installing on cPanel

The list runs on Apache with PHP 8.4 or newer (the server's `ea-php85` works). It is deployed as the files of a release
([DEPLOY.md](DEPLOY.md)); this page is what the server needs besides the files, once.

## 1. PHP

In cPanel, **MultiPHP Manager**: give the subdomain (`games.dragonsys.org`) PHP 8.5 (`ea-php85`) or another version that
is still maintained, 8.4 or newer. The extensions `pdo_mysql`, `mbstring`, `curl` and `gd` must be on (**MultiPHP INI Editor**
or **Select PHP Version**, depending on the host; `gd` cleans the games' icons and must read PNG, and should read JPEG, GIF and
WebP too). A page that says which extension is missing shows if one is not.

The subdomain's document root is the folder the deploy fills (`CPANEL_PATH`). The `.htaccess` in it sends every request to
`public/` and keeps `src/`, `config/`, `scripts/`, `database/`, `looks/` and `storage/` from being read directly. It
leaves `/.well-known/acme-challenge/` (and `pki-validation/`) alone, so certificate renewals keep working.

## 2. The database

In **MySQL Databases**: create a database and a user, and add the user to the database with all privileges. cPanel
prefixes both names with the account name.

## 3. config/local.php

Create `config/local.php` in the site's folder (the deploy never touches it). It returns only the settings that differ
from `config/config.php`:

```php
<?php
return [
    'db' => ['host' => 'localhost', 'name' => 'account_gameslist', 'user' => 'account_gameslist', 'pass' => '<the password>'],
    'cron' => ['key' => '<a key of at least 32 characters, see step 5>'],
];
```

Other settings, all optional (their defaults are in `config/config.php`): `rate_limit` (`window` in seconds, `max`),
`max_games`, `remove_after_days`, `icon_recheck_days` (how often a stored icon is asked about again, 7), `cron.budget` and `client_ip_header` (only behind a proxy that you trust: the server
variable that holds the client's address).

## 4. The tables

From **Terminal** (or SSH) in the site's folder:

```sh
/usr/local/bin/ea-php85 scripts/install.php
```

It creates the tables, and adds any column an update brought to a table that exists (the icon columns, for one). It is safe to
run again, so run it after every update that the changelog says changes the database.

Games' icons are kept in `storage/icons/`, which the list creates on the first icon. The folder must be writable by the
site's PHP; the deploy leaves `storage/` alone, so the icons survive an update. If it cannot be written, games simply have no
icon and the reason is kept in the game's row (`icon_error`).

## 5. The hourly check

The list reads every game about once an hour. There are two ways to start it; use one.

**By curl (the usual one).** First make a key, at least 32 characters, and put it in `config/local.php` as `cron.key`:

```sh
php -r 'echo bin2hex(random_bytes(32));'
```

Then, in cPanel **Cron Jobs**, add this at once an hour:

```
17 * * * * curl -fsS -X POST -H 'X-Cron-Key: <the key from config/local.php>' https://games.dragonsys.org/cron/check > /dev/null
```

`POST /cron/check` runs the same check as the script. It is off (404) until `cron.key` is set to 32 characters or more.
The key goes in the `X-Cron-Key` header, never in the address. A wrong or missing key gets 403 and counts against the
client's rate limit. The answer is one line of plain text, such as
`checked 12, updated 11, marked not answering 1, removed 0, left for next run 0`; `curl -f` makes an error (403, 409, 5xx)
fail, so cron mails it. Note that cPanel shows the cron line to anyone with access to the account, so the key is only as
private as the account.

The run has a time budget (`cron.budget`, 25 seconds) so it fits a web timeout: it reads the games whose last read is
oldest first, starts no new read once the budget is spent, and leaves the rest for the next run ("left for next run").
A read takes at most 10 seconds, so a run lasts at most about the budget plus 10 seconds. With many games, run it more
often than hourly. Only one run works at a time: a second caller gets 409 "A check is already running".

**By the PHP command line (the alternative).**

```
17 * * * * /usr/local/bin/ea-php85 /home/<account>/games.dragonsys.org/scripts/check_games.php > /dev/null
```

With no budget it reads every game, however long that takes. `--budget=25` gives it one. It prints a line for each game
that was removed or did not answer, and a summary; with `> /dev/null` cron mails only errors. Use `/usr/local/bin/ea-php85`
(not plain `php`, which may be another version) and the real path of the site's folder.

## 6. Checking it works

```sh
curl -sI https://games.dragonsys.org/ | head -n 1                  # HTTP/2 200
curl -s https://games.dragonsys.org/games.json                     # {"format":1,"games":[]}
curl -s -o /dev/null -w '%{http_code}\n' https://games.dragonsys.org/src/Version.php   # 403 (not served)
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://games.dragonsys.org/cron/check # 404 (no key) or 403 (a key, none sent)
```

Join a real game with `https://games.dragonsys.org/join?url=<the game's address>`.

## Updating

Publishing a release uploads the files. `config/local.php` and `storage/` stay. Run `scripts/install.php` again when the
changelog mentions a new table.
