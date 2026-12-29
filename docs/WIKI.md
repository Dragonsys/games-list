# The wiki

The site has room for one wiki that covers all the games, at `/wiki/`. It runs on [MediaWiki](https://www.mediawiki.org/)
(the current long-term support release), which is not part of this repository: it is uploaded to `public/wiki/` on the
server by hand and set up there. This page covers what the list's side does for it, and how to set it up so it sits
well next to the list.

## What the list does for it

The deploy never sends, changes or removes anything in `public/wiki/`, so the wiki's files, its uploads and its
`LocalSettings.php` stay as they are through every release ([DEPLOY.md](DEPLOY.md)). The folder is in `.gitignore`, so
a local copy is never committed.

`public/.htaccess` gives the wiki its own addresses. A folder of the wiki gets its closing slash (`/wiki` goes to
`/wiki/`, `/wiki/mw-config` to `/wiki/mw-config/`), the wiki's own files and folders are served as they are, and any
other address under `/wiki/` goes to the wiki's `index.php`. That is what lets pages have short addresses such as
`/wiki/Main_Page` and `/wiki/LoGD:Forest`. The host check covers the wiki too, so it answers only on
games.dragonsys.org. The "Apache rules" check in CI tests all of this against a stand-in wiki.

The wiki is its own software, with accounts and cookies of its own that the list's privacy page (`/privacy`) does not
describe, so bring that page up to date before anyone can sign up.

## Setting it up

1. Upload MediaWiki's files into `public/wiki/`, so that `public/wiki/index.php` is MediaWiki's own.
2. Open `https://games.dragonsys.org/wiki/mw-config/` and follow the installer. Give it the list's database and user,
   and set the table prefix to `wiki_`, so its tables can never meet the list's (`gl_games` and `gl_rate_limits`, from
   the `db.prefix` setting in [INSTALL.md](INSTALL.md)). Day to day, MediaWiki needs only `SELECT`, `INSERT`,
   `UPDATE` and `DELETE`, but its installer and `update.php` change tables, so grant `CREATE`, `ALTER`, `DROP`, `INDEX`,
   `CREATE TEMPORARY TABLES` and `LOCK TABLES` as well, in cPanel's **MySQL Databases**. Never grant `FILE`.
3. Put the `LocalSettings.php` the installer offers into `public/wiki/`, then add the short-address settings below.

```php
$wgScriptPath = '/wiki';
$wgArticlePath = '/wiki/$1';
$wgUsePathInfo = true;
```

MediaWiki's own guide prefers the scripts and the pages in different folders. Here they share `/wiki/`, which works
because the rules serve a real file first. The one thing to avoid is a page whose name is also the name of a file or
folder in `public/wiki/`, such as `index.php` or `images`, since the file wins.

## One namespace for each game

Each game gets its own [namespace](https://www.mediawiki.org/wiki/Manual:Using_custom_namespaces), so its pages stay
apart from every other game's. Legend of the Green Dragon's forest is `LoGD:Forest`, and another game's forest can have
the same name in its own namespace. A namespace also gives each game its own search, its own list of pages under
Special:AllPages, and its own front page, which by custom is `<Namespace>:Main Page`. Categories tag pages within a
game, and templates make the boxes for monsters, items and the like.

A namespace is two numbers, one for the pages and the odd number above it for their talk pages, both from 3000 up. Add a
block like this to `LocalSettings.php` for each game, with the next pair of numbers:

```php
define('NS_LOGD', 3000);
define('NS_LOGD_TALK', 3001);
$wgExtraNamespaces[NS_LOGD] = 'LoGD';
$wgExtraNamespaces[NS_LOGD_TALK] = 'LoGD_talk';
$wgContentNamespaces[] = NS_LOGD;
$wgNamespacesToBeSearchedDefault[NS_LOGD] = true;
$wgNamespacesWithSubpages[NS_LOGD] = true;
```

A namespace's name is part of every address in it, so pick it once and keep it. Short names read best in an address,
like `LoGD` for Legend of the Green Dragon or `BNT` for BlackNova Traders. Never take a number back for another game,
because MediaWiki stores pages by that number.
