# Looks

A look makes a view of the list look like the game it is for. The looks belong to the list, not to the games: they are
files in this repository, chosen by whoever runs the list, so a listed game can never change how the list looks.

## Where a look lives

```
looks/<engine key>/                  the look of an engine's view (/realmforge)
looks/<engine key>/<game key>/       the look of one game's view (/realmforge/baronies)
```

The keys are the engine's and game's `key` from their listings (lower case letters, digits and dashes). A view with no
folder uses the plain look (`public/assets/default.css`). Every file is optional:

| File | What it does |
|------|--------------|
| `look.json` | The view's `title`, a short `intro` (plain text) and the order and labels of the `columns`. |
| `style.css` | The view's stylesheet. It loads after the list's own, so it only has to change what differs. |
| `header.png` (or `.jpg`, `.webp`) | A picture across the top of the view. |
| `background.png` (or `.jpg`, `.webp`) | A picture behind the page, which `style.css` uses. |
| `icon.png` | The view's icon, in the browser tab and beside the title. |

Nothing else in the folder is served, and a look holds no script. The files are served by the list itself from
`/look/<engine key>/<file>` and `/look/<engine key>/<game key>/<file>`; no request can reach any other path.

## look.json

```json
{
  "title": "RealmForge games",
  "intro": "Browser empire games built on the RealmForge engine.",
  "columns": [
    { "key": "name", "label": "Game" },
    { "key": "players", "label": "Empires" },
    { "key": "round", "label": "Round" }
  ]
}
```

- `title`: up to 80 characters. The default is the engine's or game's name.
- `intro`: up to 1000 characters of plain text (it is escaped; no HTML, no Markdown).
- `columns`: the columns of the table, in order, each with a `key` and a `label` (the header text) of up to 40
  characters. Every game is one row, with the fields side by side. The keys are `name` (the game's name as a link, and
  the not-answering mark), `description`, `game` (engine and game names, linking to their views, and the engine's
  version), `signup` (a small "Open" or "Closed" pill), `players` (the player count and the active count, each\n  shown only when the game sends it, or "hidden" when it sends neither), `round` (its name,
  then its start and end on a line each), `language`, `checked` (last checked) and `extra` (the game's own facts, one
  "Name: value" line each). A column left out is not shown. With no `columns`, every column shows in this order.

  The description has no column of its own: it sits under the game's name, in the name column, in smaller muted text.
  A look's `description` entry only says whether it shows (its label is not used). A look that lists `description` but
  not `name` still gets a name column, with the description in it; a look that lists `name` but not `description`
  shows the name alone.

A `look.json` that is not valid, is over 16 KB, or has a part of the wrong type is ignored (that part falls back); a column
with an unknown key is left out.

## Falling back

A game's look falls back to its engine's for anything it leaves out, field by field: its own `title`, `intro` and
`columns` win, then the engine's, then the list's defaults. The stylesheets stack: the plain look, then the engine's
`style.css`, then the game's, so a game's `style.css` only changes what differs from its engine's. A header picture and an
icon come from the game's folder if it has one, else the engine's.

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

Keep the page background at `#000a1e` so every view sits with the logo, and keep every text and background pair at a
contrast ratio of 4.5:1 or more (3:1 for large text). The plain look's ratios: beige text 15.50 on the page, 14.79 on
an alternate row and 13.16 on a panel; headings 17.95; secondary text 10.87 on the page and 9.24 on a panel; links
11.83 on the page, 11.29 on an alternate row and 10.05 on a panel (hover 14.97); button text and "Open" pill text 11.83;
"Closed" 8.37; "not answering" 7.42; the border of a form control 5.21 on a panel and 6.13 on the page. The dark green
(4.37 on the page) is used for a border only.

The page and the table take the full width of the window (with 1.5rem at the sides). Rows are told apart by a thin line
and a faint shade on every other row, without cell borders. On a narrow screen the rows stay rows, and the table
scrolls sideways inside its frame.

The header is centred: the site's logo (`site-logo`, which has the same navy as the page), the menu (its links have a
dash between them, drawn by the stylesheet) and the page name (the `h1`). A look's `header.*` picture goes above them.

The markup has the classes `site` (the header and the footer), `site-name`, `site-logo`, `look-header`, `look-icon`,
`intro`, `count`, `admins`, `table-wrap`, `games` (the table), `col-<column key>` on each header and cell, `game-icon`
(the game's icon, 24x24, before its name), `game-link`, `description`, `engine`, `variant`, `version`, `pill`
(`pill-open` or `pill-closed`), `badge`, `not-answering` (a row), `round-name`, `round-starts`, `round-ends`, `extra`,
`hidden-counts`, `none`, `filters`, `copyright` (the footer's last line: the copyright, the version, the source link and the privacy policy link)
and `privacy` (the privacy policy's text).

See `looks/realmforge/` and `looks/bnt-enhanced/` for examples. A look sets the same `--bg` and its own accent: `looks/realmforge/` uses
`#e0a526` (9.02 on the page, 7.42 on its panel) and `looks/bnt-enhanced/` uses `#3fc1ff` (9.68 and 7.87); both keep
the logo's text, so the beige is 15.50 on the page and 12.74 or 12.60 on their panels.

To use a picture, name it from `style.css` with a relative address, which resolves inside the folder that holds the
stylesheet:

```css
body { background: var(--bg) url("background.webp") center top / cover fixed; }
```

The page allows pictures and stylesheets from the list only (a content security policy), so a look cannot load anything
from another site: `@import` of another host and remote `url(...)` do not work, and there is no way to run script. A game
look that wants the engine's background keeps using the engine's stylesheet; one that has its own `background.*` must
say so in its own `style.css`.

## Adding a look

1. Make the folder `looks/<engine key>/` (or `.../<game key>/`).
2. Add `look.json` and `style.css`, and pictures if wanted. Pictures are generated or supplied by the person who runs the
   list; the list's code makes none.
3. Run the list locally (see [DEVELOPMENT.md](DEVELOPMENT.md)) and open the view.
4. Open a pull request. A release deploys it.
