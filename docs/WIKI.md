# The wiki

The site has room for one wiki that covers all the games, at `/wiki/`. It runs on [MediaWiki](https://www.mediawiki.org/)
(the current long-term support release), which is not part of this repository: it is uploaded to `public/wiki/` on the
server by hand and set up there. This page covers what the list's side does for it, how the live wiki was set up so it
sits well next to the list, and how its namespaces are handed out.

## What the list does for it

The deploy never sends, changes or removes anything in `public/wiki/`, so the wiki's files, its uploads and its
`LocalSettings.php` stay as they are through every release ([DEPLOY.md](DEPLOY.md)). The folder is in `.gitignore`, so
a local copy is never committed. For the same reason, anything else the wiki needs to keep on the server, such as the
folder for deleted uploads, belongs either inside `public/wiki/` or outside the site's web folder altogether, never
elsewhere in the deployed tree, because the deploy removes whatever it doesn't know.

`public/.htaccess` gives the wiki its own addresses. A folder of the wiki gets its closing slash (`/wiki` goes to
`/wiki/`, `/wiki/mw-config` to `/wiki/mw-config/`), the wiki's own files and folders are served as they are, and any
other address under `/wiki/` goes to the wiki's `index.php`. That is what lets pages have short addresses such as
`/wiki/Main_Page` and `/wiki/LoGD:Forest`. The host check covers the wiki too, so it answers only on
games.dragonsys.org. The "Apache rules" check in CI tests all of this against a stand-in wiki.

The wiki is its own software, with its own accounts and sign-in cookies, and the list's privacy page (`/privacy`) has a
section that says so. If the wiki ever changes in a way a visitor would care about, such as opening public sign-up or
turning email on, update that section first.

## Setting it up

Do one thing before the installer runs. If uploads are to be on, the installer asks for a folder for deleted files, and
that folder should sit outside `public_html`, for example `/home/<account>/wiki-deleted`. Create it first, so that no
deploy can sweep it away.

1. Upload MediaWiki's files into `public/wiki/`, so that `public/wiki/index.php` is MediaWiki's own. The release
   includes a `vendor/` folder of about 20,000 files, and it has to go up too: without it, every page says that
   dependencies must be installed with Composer. The `tests/` folder (about 3,400 files) is not needed to run the wiki
   and can stay behind.
2. Open `https://games.dragonsys.org/wiki/mw-config/` and follow the installer. Give it the list's database and user,
   and keep the installer's own table prefix, `mw_`. Any prefix other than the list's `gl_` does the job, and this one
   keeps the wiki's tables apart from the list's (`gl_games` and `gl_rate_limits`, from the `db.prefix` setting in
   [INSTALL.md](INSTALL.md)). Day to day, MediaWiki needs only `SELECT`, `INSERT`, `UPDATE` and `DELETE`, but its
   installer and `update.php` change tables, so grant `CREATE`, `ALTER`, `DROP`, `INDEX`, `CREATE TEMPORARY TABLES` and
   `LOCK TABLES` as well, in cPanel's **MySQL Databases**. Never grant `FILE`.
3. At the end the installer offers `LocalSettings.php` as a download. Upload it into `public/wiki/` itself, next to
   `index.php` and not into `mw-config/`, and set its permissions to 600, because it holds the database password and
   the secret keys.
4. Correct the addresses in `LocalSettings.php`. The domain's top `.htaccess` maps every address onto `public/`, so the
   installer guesses wrong. It may write `$wgServer` with `/wiki` on the end, which doubles every path (`/wiki/` then
   redirects to `/wiki/wiki/Main_Page`), and it guesses `$wgScriptPath` as `/public/wiki`. They should read as below.
   The favicon and the logo reuse the list's own files.

```php
$wgServer = 'https://games.dragonsys.org';
$wgScriptPath = '/wiki';
$wgArticlePath = '/wiki/$1';
$wgUsePathInfo = true;
$wgFavicon = '/favicon.ico';
$wgLogos = ['1x' => '/assets/icon-180.png', 'icon' => '/assets/icon-180.png'];
```

`$wgServer` is the bare host with no path, and `$wgScriptPath` is the only place that says where the wiki lives.
MediaWiki's own guide prefers the scripts and the pages in different folders. Here they share `/wiki/`, which works
because the rules serve a real file first. The one thing to avoid is a page whose name is also the name of a file or
folder in `public/wiki/`, such as `index.php` or `images`, since the file wins.

The live wiki uses the Creative Commons BY-NC-SA 4.0 license, like the projects themselves. Only approved accounts can
edit, outbound email is off, and uploads are on. Instant Commons is off, because it would make readers load images from
Wikimedia's servers, which the list never does. There is no object cache, since Memcached isn't available on the host;
if APCu is enabled there later, `$wgMainCacheType = CACHE_ACCEL;` turns it on.

## Watching the file count

The host limits the account to 200,000 files. cPanel shows the count as File Usage under Statistics. MediaWiki alone is
about 28,000 files, and every uploaded image adds a thumbnail for each size it is shown at, so the count grows with the
wiki. When the limit is reached, every write fails with "Disk quota exceeded" even though there is disk space left. The
deploy of 0.9.0 failed exactly that way, so look at File Usage now and then, and before a big upload.

## Namespaces

Each engine or family of games gets its own [namespace](https://www.mediawiki.org/wiki/Manual:Using_custom_namespaces),
so its pages stay apart from every other game's. Legend of the Green Dragon's forest is `LoGD:Forest`, and another
game's forest can have the same name in its own namespace. A namespace also gives its games their own search, their own
list of pages under Special:AllPages, and their own front page, which by custom is `<Namespace>:Main Page`. Categories
tag pages within a game, and templates make the boxes for monsters, items and the like.

The namespaces in use are these:

| Namespace | Number | Talk | Used for |
|-----------|--------|------|----------|
| `LoGD` | 3000 | 3001 | Legend of the Green Dragon |
| `BNT` | 3002 | 3003 | BlackNova Traders |
| `RealmForge` | 3004 | 3005 | every RealmForge game |

RealmForge's games are its rulesets, such as Dynasty, Ashen Baronies and The Glass Falcon, and they live as subpages of
the one `RealmForge` namespace, for example `RealmForge:Dynasty/Turns`. That way the add-on games don't each take a
number. It works because subpages are switched on for the namespace, which the block below does. The next free pair is
3006 and 3007.

A namespace is two numbers, one for the pages and the odd number above it for their talk pages, both from 3000 up. Add a
block like this to `LocalSettings.php` for each one, with the next pair of numbers:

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
