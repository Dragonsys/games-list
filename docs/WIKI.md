# The wiki

The site has room for one wiki that covers all the games, at `/wiki/`. It runs on [MediaWiki](https://www.mediawiki.org/)
(the current long-term support release), which is not part of this repository: it is uploaded to `public/wiki/` on the
server by hand and set up there. This page covers what the list's side does for it, how the live wiki was set up so it
sits well next to the list, how its theme is put together, how its namespaces are handed out, and how the working
sessions sign in as bots to keep its pages up.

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

The wiki has no privacy page of its own, because the list's policy at `/privacy` covers it. This sends the footer's
"Privacy policy" link there instead of to a wiki page:

```php
$wgHooks['SkinAddFooterLinks'][] = static function ( $skin, $key, &$footerItems ) {
    if ( $key === 'places' ) {
        $footerItems['privacy'] = '<a href="/privacy">' . htmlspecialchars( $skin->msg( 'privacy' )->text() ) . '</a>';
    }
};
```

Leave the parameter types off and don't use `Html`. Both classes now live in MediaWiki's namespaces, and an earlier
version of this hook that named them without one stopped every page of the 1.47 wiki with a fatal error.

## The theme

The wiki wears the list's colours, and each game's namespace wears that game's own. The stylesheet is kept here as
[wiki/Vector.css](wiki/Vector.css). It lives on the wiki as the page `MediaWiki:Vector.css`, which only an interface
administrator can save (the bots can't), so a change is made in this file first and then pasted over the whole of that
page. Nothing in `docs/` is deployed, so the file is a record and a starting point, not something the site reads.

It is written for the classic Vector skin, the wiki's default. Every colour it uses comes from a short list of
`--gw-` variables at the top: the page background, the panel colour for boxes, the lines, the alternate table row, body
text, muted text, headings, links and their hover colour, a darker accent for bars and the border of form fields. Change
a variable and everything that uses it follows.

A game's namespace gets its own look from one block near the bottom of the file. MediaWiki puts the namespace number on
every page's `<body>` as a class, `ns-3002` for BNT for example, so a block for `ns-3002` and its talk pages (`ns-3003`)
redefines the variables there and nowhere else. The block can add a few rules of its own, such as a heading font, and it
ends with the rule that puts the game's logo in the corner. The blocks for LoGD, BNT and RealmForge were tuned by each
game's own sessions, which send back their block and have it merged into the file. A new namespace gets a block in the
same way. Its colours come from the game's look in `looks/<game>/style.css`, which keeps the wiki and the list in step.

A few things in the file are there for a reason that isn't obvious from the page:

- The edit box stays light, as MediaWiki draws it, because wikitext is much easier to read and edit that way. The
  syntax-highlighting editor draws its selection in a layer behind the text, so the text area itself has to stay
  see-through, or a selection can't be seen.
- Image frames and their captions are recoloured with rules as specific as MediaWiki's own, because its rule paints a
  white background behind every image, and the art is drawn on a transparent one.
- Infoboxes, navboxes and the notice on generated pages are recoloured with `!important`. Their templates set light
  colours inline, as Wikipedia's do, and an inline style beats the stylesheet otherwise. Any template that uses the
  `infobox` or `navbox` class picks up the namespace's colours this way.
- The licence and "Powered by MediaWiki" badges are hidden from the footer. The licence is still named in words just
  above them.

The logos are uploaded files, in the "Wiki logos" category: `Wiki logo Games 160.png` and its 320-pixel copy
`Wiki logo Games.png` for the shared pages, and a 270-pixel square with a transparent background for each game, shown at
135 pixels. The main logo is the wiki's own setting, so these lines go in `LocalSettings.php`, and the theme only fixes
its size at 160 pixels (the skin would otherwise draw the sharp copy at 135):

```php
$wgLogos = [
	'1x' => '/wiki/images/5/50/Wiki_logo_Games_160.png',
	'2x' => '/wiki/images/e/e9/Wiki_logo_Games.png',
];
```

MediaWiki leaves the site's stylesheet off the pages that handle passwords, such as Log in and Preferences, so that
nobody who managed to edit it could restyle the login form. Only interface administrators can edit it here, so the wiki
turns that off to give those pages the theme too:

```php
$wgAllowSiteCSSOnRestrictedPages = true;
```

If anyone else is ever given the right to edit the site's CSS, think again about that line.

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

## Bot accounts for the sessions

The wiki's pages are kept up by automated sessions on my PC, and each game family has one bot account that all of
its sessions share. There are four: `Games-List` for the main namespace, which holds the pages about the site and the
list; `Logd` for Legend of the Green Dragon, shared by the game's session and its module sessions; `Bnt` for BlackNova
Traders; and `Rf` for RealmForge, shared by the engine's session and the add-on session, because the add-on games live
in the `RealmForge` namespace as subpages. A bot can edit only its own namespace, so a session that writes about Legend
of the Green Dragon cannot touch the RealmForge pages by mistake, and the history shows which family changed what.
Template, File and Category pages stay open to every bot.

The limits come from custom rights, one for each namespace, and `$wgNamespaceProtection`, which asks for that right
before a page in the namespace can be edited. Add this to `LocalSettings.php` next to the namespace blocks above:

```php
// Each bot may edit only its own namespace; Template, File and Category stay shared
$wgAvailableRights = array_merge( $wgAvailableRights, [ 'edit-main', 'edit-logd', 'edit-bnt', 'edit-realmforge' ] );
$wgNamespaceProtection[NS_MAIN] = $wgNamespaceProtection[NS_TALK] = [ 'edit-main' ];
$wgNamespaceProtection[3000] = $wgNamespaceProtection[3001] = [ 'edit-logd' ];
$wgNamespaceProtection[3002] = $wgNamespaceProtection[3003] = [ 'edit-bnt' ];
$wgNamespaceProtection[3004] = $wgNamespaceProtection[3005] = [ 'edit-realmforge' ];
foreach ( [ 'sysop', 'editor' ] as $group ) {
    foreach ( [ 'edit-main', 'edit-logd', 'edit-bnt', 'edit-realmforge' ] as $right ) {
        $wgGroupPermissions[$group][$right] = true;
    }
}
$wgGroupPermissions['games-list-bot']['edit-main'] = true;
$wgGroupPermissions['logd-bot']['edit-logd'] = true;
$wgGroupPermissions['bnt-bot']['edit-bnt'] = true;
$wgGroupPermissions['realmforge-bot']['edit-realmforge'] = true;
// A bot password only carries the rights of the grants ticked for it, so the namespace rights join "Edit existing pages"
foreach ( [ 'edit-main', 'edit-logd', 'edit-bnt', 'edit-realmforge' ] as $right ) {
    $wgGrantPermissions['editpage'][$right] = true;
}
```

Once a namespace is protected this way, only a group that holds its right can edit there. That is why the loop gives all
four rights to `sysop` and to `editor`. The `editor` group is for the approved human editors, who would otherwise be
shut out of every protected namespace. The group exists as soon as the settings above mention it, and a user is
put in it at Special:UserRights. Each bot goes into its own group there as well: `Games-List` into
`games-list-bot`, `Logd` into `logd-bot`, `Bnt` into `bnt-bot` and `Rf` into `realmforge-bot`.

The last loop matters more than it looks. A bot signs in with a bot password, and a bot password only carries the rights
that belong to the grants ticked for it. MediaWiki doesn't know which grant a custom right belongs to, so without that
loop every bot would sign in fine and then be refused in its own namespace. When another game gets a namespace, add its
right, its protection line, its bot group and its grant line in the same way.

### Creating a bot

I do this once for each bot, and nobody else can, because it needs the bot's own sign-in.

1. Create the account at Special:CreateAccount while signed in as an administrator, with the bot's name, for example
   `Logd`. Give it a long random password that is never used again, since only the bot password will be needed.
2. Open Special:UserRights, find the account and add its group (`logd-bot` and so on).
3. Sign in as the bot in a private window and open Special:BotPasswords. Enter `sessions` as the bot's name and tick
   these grants: basic rights, high-volume editing, edit existing pages, create, edit and move pages, upload new files,
   and upload, replace and move files. To be safer still, limit the use of the password to my own IP address.
4. MediaWiki shows the login name, which is `Logd@sessions`, and a generated password, once. Copy both into the
   bot's file straight away.

The file is plain text with two lines, one file for each bot, named after it:

```ini
user = Logd@sessions
password = the-generated-password
```

It goes in `C:\Users\<you>\.wiki\<name>.ini`: `games-list.ini`, `logd.ini`, `bnt.ini` and `realmforge.ini`. Every
session of a family uses that family's file. From WSL, point the tool at the same folder with
`export WIKI_BOTS_DIR=/mnt/c/Users/<you>/.wiki`. The password stays in that file. It never goes into a repository,
an issue, a pull request or a chat, and a session that is asked to show it should refuse. If it ever leaks, delete the
bot password at Special:BotPasswords and make a new one.

### Using the tool

`scripts/wiki_bot.php` does the work. It uses no libraries beyond PHP's curl extension, it is not deployed to the site,
and it never prints the password, even when the wiki sends something back that contains it. The folder with the files
is `--config-dir`, else the `WIKI_BOTS_DIR` environment variable, else `~/.wiki`; the API address is `--api`, else
`WIKI_API`, else `https://games.dragonsys.org/wiki/api.php`, and it has to be an https address. Where the file system
reports meaningful modes, the tool refuses a file that others can read (`chmod 600` fixes that); under `/mnt/` in WSL
and on Windows the check is skipped.

```sh
php scripts/wiki_bot.php --bot logd whoami
php scripts/wiki_bot.php --bot logd get "LoGD:Forest"
php scripts/wiki_bot.php --bot logd put "LoGD:Forest" forest.wiki --summary "Add the monster table"
php scripts/wiki_bot.php --bot logd upload dragon.webp "Green dragon.webp" --description-file dragon.txt
php scripts/wiki_bot.php --bot logd delete "LoGD:Old page" --reason "Moved to LoGD:Forest"
```

Run `whoami` first after setting a bot up: it shows the name the wiki sees, the groups and the editing rights, so a
missing group shows up before the first edit fails. `get` prints the page's wikitext and ends with status 3 when there
is no such page. `put` creates or replaces a page and says whether it was new, changed or unchanged, so running it
again on the same file is harmless. `upload` stops quietly when the same file is already there, and refuses to
overwrite a different one unless `--replace` is given. `delete` works only if the account's group may delete pages,
which the bot groups above do not, so it ends with the wiki's own refusal; an administrator can delete instead. Any
error from the wiki is shown with its code, and the tool ends with a status other than 0.
