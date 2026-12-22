# Installing on cPanel

The list runs on Apache with PHP 8.5 or newer (the server's `ea-php85`). It is deployed as the files of a release
([DEPLOY.md](DEPLOY.md)); this page is what the server needs besides the files, once. Do the steps in this order, and
start them after the first release has been published and its deploy has finished (the site's folder then holds the
list's files).

## 1. PHP

In cPanel, **MultiPHP Manager**: give the subdomain (`games.dragonsys.org`) PHP 8.5 (`ea-php85`) or another version that
is still maintained, 8.5 or newer. The extensions `pdo_mysql`, `mbstring`, `curl` and `gd` must be on (**MultiPHP INI Editor**
or **Select PHP Version**, depending on the host; `gd` cleans the games' icons and must read PNG, and should read JPEG, GIF and
WebP too). A page that says which extension is missing shows if one is not.

The subdomain's document root is the folder the deploy fills (`CPANEL_PATH`), which on the live server is
`/home/<account>/public_html/domains/games`. The `.htaccess` in it sends every request to
`public/` and keeps the app's own folders (`src/`, `config/`, `scripts/`, `database/`, `looks/`, `storage/`, `tests/`,
`docs/`, `art/`), dot files and the top-level notes (`README.md`, `CHANGELOG.md`,
`SECURITY.md`, `CONTRIBUTING.md`, `LICENSE`) from being read directly.
It leaves `/.well-known/acme-challenge/` (and `pki-validation/`) alone, so certificate renewals keep working. It answers
only to `games.dragonsys.org`: a request with any other host name gets 403, because the folder (such as
`public_html/domains/games`) also sits inside the main domain's folder. `public/.htaccess` checks the same, since a
folder's own rewrite rules replace its parent's. To run the list under another name, change the name in both files.

The deploy folder does not have to be outside `public_html` (the live site's is inside it), but the safer choice is to
let the web server see only `public/`: keep the deploy folder outside `public_html` (such as
`/home/<user>/games.dragonsys.org`, which is then the `CPANEL_PATH`), and in cPanel → **Domains** set the subdomain's
**Document Root** to that folder plus `/public`. Then the code and `config/local.php` stay out of reach even if an
`.htaccess` file is ever skipped. In that setup the top `.htaccess` is never read, so only `public/.htaccess` applies:
it has the host check and sends every request that is not a file to the app, so nothing else changes. The deploy keeps
cPanel's own lines in `public/.htaccess` (the PHP version is then written there), and leaves cPanel's `.well-known/` and
`cgi-bin/` alone in `public/` too.

## 2. The database

In **MySQL Databases**: create a database and a user, and add the user to the database with these privileges:
`SELECT`, `INSERT`, `UPDATE` and `DELETE` (the list's daily work), and `CREATE` and `ALTER` (for `scripts/install.php`,
which makes the tables and adds new columns on an upgrade). It needs no others. cPanel
prefixes both names with the account name, so write down the full names and the password.

## 3. config/local.php

Make a key for the hourly check first, at least 32 characters. In **Terminal** (or SSH), in the site's folder:

```sh
/usr/local/bin/ea-php85 -r 'echo bin2hex(random_bytes(32));'
```

Then create `config/local.php` in the site's folder, with cPanel's **File Manager** or from the terminal (the deploy never
touches this file). It returns only the settings that differ from `config/config.php`:

```php
<?php
return [
    'db' => ['host' => 'localhost', 'name' => 'account_gameslist', 'user' => 'account_gameslist', 'pass' => '<the password>'],
    'cron' => ['key' => '<the key you just made>'],
];
```

`db.host` is `localhost` on cPanel; `db.port` is 3306 unless the server says otherwise. Other settings, all optional
(their defaults are in `config/config.php`): `db.port`, `rate_limit` (`window` in seconds, 600, and `max`, 20),
`max_games` (2000), `remove_after_days` (3), `icon_recheck_days` (how often a stored icon is asked about again, 7),
`cron.budget` (25 seconds) and `client_ip_header` (only behind a proxy that you trust: the server variable that holds the
client's address, such as `HTTP_X_FORWARDED_FOR`). Without `cron.key` the hourly check cannot be started over HTTP
(step 5).

## 4. The tables

In **Terminal** (or SSH), in the site's folder:

```sh
/usr/local/bin/ea-php85 scripts/install.php
```

It prints "The tables are in place." and adds any column an update brought to a table that exists (the icon columns, for
one). It is safe to run again, so run it after an update that the changelog says changes the database. The script only
runs from the command line. If the host has no Terminal and no SSH, either add a cron job that runs it once and delete the
job after it has run (`/usr/local/bin/ea-php85 /home/<account>/public_html/domains/games/scripts/install.php`), or import
`database/schema.sql` in phpMyAdmin (**Import**, with the database selected): it holds the same statements for a new
database (an existing one needs the script).

Games' icons are kept in `storage/icons/`, which the list creates on the first icon. The folder must be writable by the
site's PHP; the deploy leaves `storage/` alone, so the icons survive an update. If it cannot be written, games simply have
no icon and the reason is kept in the game's row (`icon_error`).

## 5. The hourly check

The list reads every game about once an hour. There are two ways to start it; use one.

**By curl (the usual one).** In cPanel **Cron Jobs**, add this at once an hour, with the key from step 3:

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

**By the PHP command line (the alternative).** No key is needed.

```
17 * * * * /usr/local/bin/ea-php85 /home/<account>/public_html/domains/games/scripts/check_games.php > /dev/null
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

Open https://games.dragonsys.org/ in a browser: it shows "Complete Games List" with no games yet. A page that says "The
list is not available right now" means the database could not be reached, so check the settings in `config/local.php`. A
page that says "Something went wrong" with the right settings usually means the tables are missing (run step 4). The
server's `error_log` says which.

## 7. Joining a first game

The game's admin turns its listing on first, so the game answers at `/.well-known/game-listing.json`. Then open
`https://games.dragonsys.org/join?url=<the game's address>` (or **Add a game** in the menu and type the address). The list
reads the listing, shows the entry, and adds it when the admin presses **Add this game**. The game then shows on the home
page and in its engine's view, and is read again every hour.

A game whose engine can register by itself needs none of this: when its admin turns the listing on, the game's server
calls `POST https://games.dragonsys.org/register` with its address and appears on the list at once (and
`POST /unregister` after the admin turns it off). There is nothing to install or configure on the list for that; the
calls share the join page's rate limit (`rate_limit`) and the `max_games` limit.

## Updating

Publishing a release uploads the files. `config/local.php` and `storage/` stay. Run `scripts/install.php` again when the
changelog mentions a new table.
