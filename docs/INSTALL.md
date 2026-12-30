# Installing on cPanel

The list runs on Apache with PHP 8.5 or newer (the server's `ea-php85`). It is deployed as the files of a release
([DEPLOY.md](DEPLOY.md)), and this page covers what the server needs besides those files, once. Do the steps in this
order, and start after the first release has been published and its deploy has finished, because the site's folder then
holds the list's files.

## 1. PHP

In cPanel's **MultiPHP Manager**, give the subdomain (`games.dragonsys.org`) PHP 8.5 (`ea-php85`), or another version
that is still maintained, as long as it is 8.5 or newer. The extensions `pdo_mysql`, `mbstring`, `curl` and `gd` must be
on (use **MultiPHP INI Editor** or **Select PHP Version**, depending on the host). `gd` cleans the games' icons, so it
must read PNG and should read JPEG, GIF and WebP too. If an extension is missing, the site shows a page that says which
one.

The subdomain's document root is the folder the deploy fills (`CPANEL_PATH`), which on the live server is
`/home/<account>/public_html/domains/games`. The `.htaccess` in it sends every request to
`public/` and keeps the app's own folders (`src/`, `config/`, `scripts/`, `database/`, `looks/`, `storage/`, `tests/`,
`docs/`, `art/`), dot files and the top-level notes (`README.md`, `CHANGELOG.md`,
`SECURITY.md`, `CONTRIBUTING.md`, `LICENSE`) from being read directly. A folder in `public/` that has its own
`index.html`, such as the game pages in `public/games/`, is served as that page, and an address that lacks the closing
slash is first sent on to the one that has it.
It leaves `/.well-known/acme-challenge/` (and `pki-validation/`) alone, so certificate renewals keep working. It answers
only to `games.dragonsys.org`: a request with any other host name gets 403, because the folder (such as
`public_html/domains/games`) also sits inside the main domain's folder. `public/.htaccess` checks the same, since a
folder's own rewrite rules replace its parent's. To run the list under another name, change the name in both files.

The deploy folder does not have to be outside `public_html` (the live site's is inside it), but the safer choice is to
let the web server see only `public/`. Keep the deploy folder outside `public_html` (such as
`/home/<user>/games.dragonsys.org`, which is then the `CPANEL_PATH`), and in cPanel's **Domains** set the subdomain's
**Document Root** to that folder plus `/public`. The code and `config/local.php` then stay out of reach even if an
`.htaccess` file is ever skipped. In that setup the top `.htaccess` is never read, so only `public/.htaccess` applies. It
has the host check, serves a folder that has its own `index.html`, gives the wiki's folder its addresses
([WIKI.md](WIKI.md)), and sends every other request that is not a file to the app, so nothing else changes. The deploy
keeps cPanel's own lines in `public/.htaccess`, where the PHP version is then written, and it leaves cPanel's
`.well-known/` and `cgi-bin/` alone in `public/` too.

## 2. The database

In **MySQL Databases**, create a database and a user, and add the user to the database with these privileges:
`SELECT`, `INSERT`, `UPDATE` and `DELETE` for the list's daily work, and `CREATE` and `ALTER` for `scripts/install.php`,
which makes the tables and adds new columns on an upgrade. The update that adds the table prefix (0.9.0) also renames
the old tables, and MySQL wants `ALTER` and `DROP` on a table it renames and `CREATE` and `INSERT` on its new name, so
grant `DROP` as well for that run (you can take it away afterwards). Nothing else is needed, unless the wiki is to share
the database and the user: it asks for a few more privileges, which [WIKI.md](WIKI.md) lists. cPanel prefixes both names
with the account name, so write down the full names and the password.

## 3. config/local.php

First make a key for the hourly check, at least 32 characters long. In **Terminal** (or SSH), in the site's folder, run:

```sh
/usr/local/bin/ea-php85 -r 'echo bin2hex(random_bytes(32));'
```

Then create `config/local.php` in the site's folder, with cPanel's **File Manager** or from the terminal. The deploy never
touches this file. It returns only the settings that differ from `config/config.php`:

```php
<?php
return [
    'db' => ['host' => 'localhost', 'name' => 'account_gameslist', 'user' => 'account_gameslist', 'pass' => '<the password>'],
    'cron' => ['key' => '<the key you just made>'],
];
```

`db.host` is `localhost` on cPanel, and `db.port` is 3306 unless the server says otherwise. The other settings are all
optional, and their defaults are in `config/config.php`. They are `db.port`, `db.prefix` (`gl_`, see below),
`rate_limit` (`window` in seconds, 600, and `max`, 20), `max_games` (2000), `per_page` (how many games a page of the
list holds, 25), `home.title`, `home.intro`, `home.show_title` and `home.show_intro` (the heading, the introduction and
whether to show each on the page that lists every game), `remove_after_days` (3), `icon_recheck_days` (how often a
stored icon is asked about again, 7), `cron.budget` (25 seconds) and `client_ip_header`. Use `client_ip_header` only
behind a proxy that you trust, and set it to the server variable that holds the client's address, such as
`HTTP_X_FORWARDED_FOR`. Without `cron.key` the hourly check cannot be started over HTTP (step 5).

`db.prefix` is put in front of the names of the list's two tables, so they are `gl_games` and `gl_rate_limits` unless
you change it. That lets the list share a database with other software, such as a MediaWiki that keeps its own tables
under `mw_`. It may hold letters, digits and underscores (up to 32), and an empty prefix means no prefix. Set it
before the first run of `scripts/install.php`, and keep it afterwards: changing it later does not move the tables.

`per_page` must be a whole number from 1 to 500, and anything else counts as 25. Visitors can pick 10, 25, 50 or 100 games
a page, and your number is added to that choice when it is not one of them.

`home.title` and `home.intro` are the heading and the introduction on the page that lists every game, which is also the
page's title in the browser and the name the privacy policy uses for the list. Each is plain text, up to 120 and 500
characters, and an empty, longer or non-text value counts as the default ("Complete Games List" and the sentence under
it). To leave the introduction off the page, set `home.show_intro` to `false`. To hide the heading, set `home.show_title`
to `false`: the heading then stays in the page for screen readers and keeps its space, so the table does not move up
under the menu, but nobody sees it, and the browser's title and the privacy policy still use `home.title`. Each switch is
`true` unless it is a real `false`, so a value such as `0` or `'no'` still shows the heading or the introduction. The
engine and game pages take their heading and introduction from their look instead, and the switches do not touch them.
For example:

```php
'home' => ['title' => 'All Our Games', 'intro' => 'Every game we run, with the next round of each.'],
```

or, to change the heading and show no introduction:

```php
'home' => ['title' => 'All Our Games', 'show_intro' => false],
```

or, to hide the heading and keep the introduction:

```php
'home' => ['show_title' => false],
```

## 4. The tables

In **Terminal** (or SSH), in the site's folder, run:

```sh
/usr/local/bin/ea-php85 scripts/install.php
```

It prints "The tables are in place." and adds any column an update brought to a table that already exists (the icon
columns, for one). When the tables an earlier version made (`games` and `rate_limits`, with no prefix) are there and the
prefixed ones are not, it renames them first, so no listing is lost. It is safe to run again, so run it after any update
that the changelog says changes the database. The script only runs from the command line. If the host has no Terminal
and no SSH, you can add a cron job that runs it once and delete the job after it has run
(`/usr/local/bin/ea-php85 /home/<account>/public_html/domains/games/scripts/install.php`). You can also import
`database/schema.sql` in phpMyAdmin (**Import**, with the database selected) for a new database, after replacing
`{prefix}` in the file with your prefix (`gl_`); an existing database needs the script, which does the renaming and the
new columns.

Games' icons are kept in `storage/icons/`, which the list creates when the first icon arrives. The folder must be
writable by the site's PHP, and the deploy leaves `storage/` alone, so the icons survive an update. If the folder can't
be written to, games simply have no icon, and the reason is kept in the game's row (`icon_error`).

## 5. The hourly check

The list reads every game about once an hour. There are two ways to start the check, and you only need one.

**By curl (the usual way).** In cPanel's **Cron Jobs**, add this to run once an hour, with the key from step 3:

```
17 * * * * curl -fsS -X POST -H 'X-Cron-Key: <the key from config/local.php>' https://games.dragonsys.org/cron/check > /dev/null
```

`POST /cron/check` runs the same check as the script. It is off (404) until `cron.key` is set to 32 characters or more.
The key goes in the `X-Cron-Key` header, never in the address, and a wrong or missing key gets 403 and counts against the
client's rate limit. The answer is one line of plain text, such as
`checked 12, updated 11, marked not answering 1, removed 0, left for next run 0`. `curl -f` makes an error (403, 409 or
5xx) fail, so cron mails it. cPanel shows the cron line to anyone with access to the account, so the key is only as
private as the account.

The run has a time budget (`cron.budget`, 25 seconds) so that it fits a web timeout. It reads the games whose last read
is oldest first, starts no new read once the budget is spent, and leaves the rest for the next run ("left for next
run"). A read takes at most 10 seconds, so a run lasts at most about the budget plus 10 seconds. With many games, run it
more often than hourly. Only one run works at a time, and a second caller gets 409 "A check is already running".

**By the PHP command line (the alternative).** This needs no key.

```
17 * * * * /usr/local/bin/ea-php85 /home/<account>/public_html/domains/games/scripts/check_games.php > /dev/null
```

With no budget it reads every game, however long that takes, and `--budget=25` gives it one. It prints a line for each
game that was removed or did not answer, and then a summary; with `> /dev/null`, cron mails only errors. Use
`/usr/local/bin/ea-php85` rather than plain `php`, which may be another version, and the real path of the site's folder.

## 6. Checking it works

```sh
curl -sI https://games.dragonsys.org/ | head -n 1                  # HTTP/2 200
curl -s https://games.dragonsys.org/games.json                     # {"format":1,"games":[]}
curl -s -o /dev/null -w '%{http_code}\n' https://games.dragonsys.org/games/            # 200 (the game pages)
curl -s -o /dev/null -w '%{http_code}\n' https://games.dragonsys.org/src/Version.php   # 403 (not served)
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://games.dragonsys.org/cron/check # 404 (no key) or 403 (a key, none sent)
```

Open https://games.dragonsys.org/ in a browser. It should show "Complete Games List" (or your `home.title`) with no games yet. A page that says
"The list is not available right now" means the database could not be reached, so check the settings in
`config/local.php`. If the settings are right and you see "Something went wrong", the tables are usually missing, so run
step 4. The server's `error_log` tells you which.

## 7. Joining a first game

The game's admin turns its listing on first, so that the game answers at `/.well-known/game-listing.json`. Then open
`https://games.dragonsys.org/join?url=<the game's address>`, or choose **Add a game** in the menu and type the address.
The list reads the listing and shows the entry, and adds it when the admin presses **Add this game**. The game then shows
on the home page and in its engine's view, and it is read again every hour.

A game whose engine can register by itself needs none of this. When its admin turns the listing on, the game's server
calls `POST https://games.dragonsys.org/register` with its address and appears on the list at once, and it calls
`POST /unregister` after the admin turns the listing off. Nothing needs installing or configuring on the list for that,
and the calls share the join page's rate limit (`rate_limit`) and the `max_games` limit.

## 8. A wiki (optional)

The site has room for one MediaWiki at `/wiki/`, shared by all the games. It is not part of the list's files, so the
deploy never touches it, and it is uploaded and set up by hand: see [WIKI.md](WIKI.md). Nothing in steps 1 to 7 depends
on it. The menu at the top of every page links to `/wiki/` whether or not the wiki is installed, so until it is, that
link leads to a "not found" page.

## Updating

Publishing a release uploads the files, and `config/local.php` and `storage/` stay as they are. Run `scripts/install.php`
again when the changelog mentions a new table or says it changes the database. Version 0.9.0 does: it puts the `gl_`
prefix on the tables, and `scripts/install.php` renames the old ones, so the list fails until that has been run. The
database user needs `DROP` for that run (step 2).
