# Looks

A look makes a view of the list look like the game it is for. The looks belong to the list, not to the games. They are
files in this repository, chosen by whoever runs the list, so a listed game can never change how the list looks.

## Where a look lives

```
looks/<engine key>/                  the look of an engine's view (/realmforge)
looks/<engine key>/<game key>/       the look of one game's view (/realmforge/baronies)
```

The keys are the `key` of the engine and of the game from their listings (lower case letters, digits and dashes). A view
with no folder uses the plain look (`public/assets/default.css`). A game finds its look through the key its listing sends,
not through its name: the bnt-enhanced engine lists itself with the key `bnt`, so its look is in `looks/bnt/`.
Every file is optional:

| File | What it does |
|------|--------------|
| `look.json` | The view's `title`, a short `intro` (plain text), whether the heading shows (`show_title`) and the order and labels of the `columns`. |
| `style.css` | The view's stylesheet. It loads after the list's own, so it only has to change what differs. |
| `header.png` (or `.jpg`, `.webp`) | A picture across the top of the view. |
| `background.png` (or `.jpg`, `.webp`) | A picture behind the page, which `style.css` uses. |
| `icon.png` | The view's icon, in the browser tab and beside the title. |
| `logo.png` (or `.webp`) | Replaces the list's logo at the top of the view. |

Nothing else in the folder is served, and a look holds no script. The list serves the files itself, from
`/look/<engine key>/<file>` and `/look/<engine key>/<game key>/<file>`, and no request can reach any other path.

## look.json

```json
{
  "title": "RealmForge games",
  "intro": "Browser empire games built on the RealmForge engine.",
  "show_title": true,
  "columns": [
    { "key": "name", "label": "Game" },
    { "key": "players", "label": "Empires" },
    { "key": "round", "label": "Round" }
  ]
}
```

`title` can be up to 80 characters, and it defaults to the engine's or game's name. `intro` is up to 1000 characters of
plain text, which is escaped, so there is no HTML and no Markdown.

`show_title` is `true` or `false` and says whether the view's heading (the `title`, or the engine's or game's name) shows
on the page. Left out, the heading shows unless the look has a logo, since a logo already says what the view is, so a
look with a `logo.png` or `logo.webp` hides its heading by default, and `"show_title": true` brings it back. Any other
value is ignored. A hidden heading is only hidden from the eye: the `h1` stays in the page, with the class
`heading-hidden`, so screen readers still read it, it keeps its space (the page does not close up beneath the menu), and
the browser tab's title is the same either way. The look's icon is not drawn beside a hidden heading, but it still shows
in the browser tab.

`columns` sets the columns of the table, in order, each with a `key` and a `label` (the header text) of up to 40
characters. Every game is one row, with the fields side by side. The keys are:

- `name`, the game's name as a link, with the not-answering mark;
- `description`;
- `game`, the engine and game names linking to their views, and the engine's version;
- `signup`, a small "Open" or "Closed" pill;
- `players`, the player count and the active count, each shown only when the game sends it, or "hidden" when it sends
  neither;
- `round`, its name, then its start and end on a line each;
- `language`;
- `checked`, when the game was last checked;
- `extra`, the game's own facts, one "Name: value" line each.

A column left out is not shown, and with no `columns` every column shows in this order.

The description has no column of its own. It sits under the game's name, in the name column, in smaller muted text, and
a look's `description` entry only says whether it shows (its label is not used). A look that lists `description` but not
`name` still gets a name column with the description in it, and a look that lists `name` but not `description` shows the
name alone.

A `look.json` that is not valid, is over 16 KB, or has a part of the wrong type is ignored, and that part falls back. A
column with an unknown key is left out.

## Falling back

A game's look falls back to its engine's for anything it leaves out, field by field. Its own `title`, `intro`,
`show_title` and `columns` win, then the engine's, then the list's defaults. (The logo rule for `show_title` looks at
the logo the view ends up with, so a game that takes its engine's logo hides its heading too.) The stylesheets stack:
the plain look, then the engine's `style.css`, then the game's, so a game's `style.css` only has to change what differs
from its engine's. A header picture, an icon and a logo come from the game's folder if it has one, and otherwise from
the engine's.

## style.css

The plain look is a dark theme in the logo's colours (sampled from `art/logo.webp`), built on custom properties, so a
look can recolour everything by setting a few of them. These are the plain look's values:

```css
:root {
    --bg: #000a1e;           /* the logo's navy: page background */
    --panel: #071a48;        /* a lighter navy: the filter bar */
    --line: #1a3268;         /* a lighter navy again: lines between rows */
    --row-alt: #02102c;      /* every other row */
    --text: #fce0b4;         /* the beige of "Games" */
    --muted: #a9c1ee;        /* light blue, secondary text */
    --star: #f6f4ec;         /* the logo's star white: headings */
    --accent: #08e81c;       /* the green of "Dragonsys": links, the button, focus */
    --accent-hover: #7dfa88;
    --accent-dark: #0c8933;  /* the dragon's green: borders only, never text */
    --accent-text: #000a1e;  /* text on the button */
    --open: #08e81c;         /* the "Open" pill */
    --control-line: #6f8fd0; /* the border of form controls */
    --closed-bg: #1c3a78;    /* the "Closed" pill */
    --closed-text: #d6e2fa;
    --warn-bg: #5a4300;      /* the "not answering" badge */
    --warn-text: #ffe29a;
}
```

Keep the plain look's page background at `#000a1e` so it sits well with the list's logo (a look that brings a logo of
its own, as the three below do, chooses a ground to suit that logo instead), and keep every text and background pair at
a contrast ratio of 4.5:1 or more (3:1 for large text). In the plain look, the beige text measures 15.50 on the page,
14.79 on an alternate row and 13.16 on a panel, and headings 17.95. Secondary text is 10.87 on the page and 9.24 on a
panel. Links are 11.83 on the page, 11.29 on an alternate row and 10.05 on a panel (14.97 on hover), and button text and
"Open" pill text are 11.83. The "Closed" pill is 8.37 and "not answering" 7.42, and the border of a form control is
5.21 on a panel and 6.13 on the page. The page links under the table use the same pairs: link text is 11.83 on the page,
the current page's text on its accent fill is 11.83, the gap marks and the "Games 26-50 of 112" line are 10.87, and the
border of a page link is 6.13. The dark green (4.37 on the page) is used for a border only.

The page and the table take the full width of the window, with 1.5rem at the sides. Rows are told apart by a thin line
and a faint shade on every other row, without cell borders. On a narrow screen the rows stay rows, and the table
scrolls sideways inside its frame.

The header is centred. It holds the site's logo (`site-logo`, which has the same navy as the page), the menu (its links
have a dash between them, drawn by the stylesheet) and the page name (the `h1`), and a look's `header.*` picture goes
above them. A look with a `logo.png` or `logo.webp` shows it in place of the site's logo, with the class `look-logo` as
well as `site-logo` (and no rounded corners). The link still goes to the list's front page and is named for the site
for screen readers.

The markup has the classes `site` (the header and the footer), `site-name`, `site-logo`, `look-logo`, `look-header`,
`look-icon`, `heading-hidden` (a heading you cannot see, which keeps its space and stays for screen readers), `intro`,
`count`, `admins`, `table-wrap`, `games` (the table), `col-<column key>` on each header and cell, `game-icon` (the game's icon, 24x24, before its name),
`game-link`, `description`, `engine`, `variant`, `version`, `pill` (`pill-open` or `pill-closed`), `badge`,
`not-answering` (a row), `round-name`, `round-starts`, `round-ends`, `extra`, `hidden-counts`, `none`, `filters`,
`pager` (the block under the table), `pager-summary`, `pager-pages` (the page links), `pager-step` (Previous and Next),
`current` (the page you are on, which is not a link), `ellipsis`, `per-page` (the page-size form), `copyright` (the
footer's last line: the copyright, the version, the source link and the privacy policy link) and `privacy` (the
privacy policy's text).

See `looks/realmforge/`, `looks/bnt/` and `looks/logd/` for examples. `looks/bnt/` follows the game's Deep Space
style: a near-black navy, `#030714`, with soft blue nebula light, text in `#e4eaf4` (16.64 on the page, 16.25 on its
panel) and a blue accent, `#5b9dff` (7.38 and 7.21, and still 5.20 where the nebula is brightest). `looks/logd/`
changes the ground as well, to the game's blue-black `#0d1117`, and uses a gold accent, `#d9a84e` (8.71 and 7.86); the
beige text measures 14.83 and 13.40 there. `looks/realmforge/` goes further and takes on the charcoal and amber of
RealmForge's admin pages, with its own text colours too: the text `#e6e3dc` measures 14.13 on the page and 12.58 on the
panel, the muted `#9a9890` 6.27 and 5.58, the accent `#d9a441` 8.05 and 7.17, and the border of the form controls
`#6a707c` 3.64 and 3.24.

The RealmForge, bnt and Legend of the Green Dragon looks all use a logo this way, generated by Dragonsys. A wide logo
with a clear background suits it best; a photo or a scene fits the header picture better.

The wiki's namespaces take their colours from the same looks, so the wiki and the list stay in step. When you change a
look's colours, check the matching block in `docs/wiki/Vector.css` ([WIKI.md](WIKI.md#the-theme)).

To use a picture, name it from `style.css` with a relative address, which resolves inside the folder that holds the
stylesheet:

```css
body { background: var(--bg) url("background.webp") center top / cover fixed; }
```

A content security policy lets the page load pictures and stylesheets from the list only, so a look cannot load anything
from another site. An `@import` of another host and a remote `url(...)` do not work, and there is no way to run script. A
game look that wants the engine's background keeps using the engine's stylesheet, and one that has its own
`background.*` must say so in its own `style.css`.

## Adding a look

1. Create the folder `looks/<engine key>/` (or `.../<game key>/`).
2. Add `look.json` and `style.css`, and pictures if you want them. The person who runs the list generates or supplies
   the pictures, and the list's code makes none.
3. Run the list locally (see [DEVELOPMENT.md](DEVELOPMENT.md)) and open the view.
4. Open a pull request. A release deploys it.
