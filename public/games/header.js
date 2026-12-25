/*
 * The header shared by the games index and every game page. Load it as the first thing in <body>:
 *
 *   <script src="../header.js"></script>     (from a game page)
 *   <script src="header.js"></script>        (from the index)
 *
 * The index always shows it. A game page shows it only when the visit came from the index or from another page in
 * games/, so a game page opened straight from a link, a bookmark or a search looks exactly as it was made. The header
 * lives in a shadow root, so the page's styles can't reach it and its styles can't reach the page.
 */
(() => {
  'use strict';

  const groups = [
    ['RealmForge worlds', [
      ['hearthvale', 'Hearthvale'],
      ['baronies', 'Ashen Baronies'],
      ['sovereign', 'Sovereign Stars'],
      ['shires', 'Shires of Arcady'],
      ['glassfalcon', 'The Glass Falcon'],
      ['seventh', 'Seventh Day'],
      ['cornerkings', 'Corner Kings'],
    ]],
    ['More games', [
      ['bnt', 'BlackNova Traders'],
      ['lotgd', 'Legend of the Green Dragon'],
    ]],
  ];

  const script = document.currentScript;
  if (!script) {
    return;
  }
  const base = new URL('.', script.src);
  const path = location.pathname;
  const onIndex = path === base.pathname || path === base.pathname + 'index.html';
  let fromGames = false;
  try {
    const ref = new URL(document.referrer);
    fromGames = ref.origin === base.origin && ref.pathname.startsWith(base.pathname);
  } catch {
    // No referrer, or not one we can read: the page was opened directly.
  }
  if (!onIndex && !fromGames) {
    return;
  }

  const current = onIndex ? '' : path.slice(base.pathname.length).split('/')[0];

  const host = document.createElement('div');
  host.setAttribute('data-games-header', '');
  // The header gets its own stacking order on every page, or the menu inside it opens behind the game page's
  // sticky nav and art. Only the index keeps it on screen; on a game page it scrolls away like the rest.
  host.style.cssText = onIndex ? 'position:sticky;top:0;z-index:2147483000' : 'position:relative;z-index:2147483000';
  const root = host.attachShadow({ mode: 'open' });

  const style = document.createElement('style');
  style.textContent = `
:host{all:initial;display:block;color-scheme:dark;font:500 15px/1.4 "Alegreya Sans",system-ui,sans-serif;color:#e8e4da}
*{box-sizing:border-box}
.bar{background:rgba(16,21,31,.96);border-bottom:1px solid #2c3850;backdrop-filter:blur(6px)}
.wrap{max-width:1100px;margin:0 auto;padding:0 20px;display:flex;align-items:center;gap:20px;min-height:54px}
a{color:inherit;text-decoration:none}
.back{color:#e0a84a;font-weight:700;font-size:16px}
.all{color:#a9b0bf}
.back:hover,.back:focus-visible,.all:hover,.all:focus-visible{text-decoration:underline}
.all[aria-current]{color:#e8e4da}
.spacer{flex:1}
details{position:relative}
summary{list-style:none;cursor:pointer;padding:7px 14px;border:1px solid #2c3850;border-radius:8px;font-size:16px;white-space:nowrap}
summary::-webkit-details-marker{display:none}
summary::after{content:"";display:inline-block;margin-left:9px;vertical-align:3px;border:5px solid transparent;border-top-color:currentColor;border-bottom:0}
details[open] summary,summary:hover,summary:focus-visible{border-color:#e0a84a;outline:none}
.panel{position:absolute;right:0;top:calc(100% + 8px);width:max-content;max-width:calc(100vw - 40px);background:#18202e;border:1px solid #2c3850;border-radius:12px;padding:10px 0;box-shadow:0 12px 32px rgba(0,0,0,.45)}
.panel p{margin:8px 18px 4px;color:#a9b0bf;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.panel a{display:block;padding:6px 18px}
.panel a:hover,.panel a:focus-visible{background:#2c3850;color:#e0a84a;outline:none}
.panel a[aria-current]{color:#e0a84a}
@media (max-width:480px){.wrap{gap:14px}.back{font-size:15px}}
`;

  const el = (tag, attrs = {}, text = '') => {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(attrs)) {
      node.setAttribute(name, value);
    }
    if (text) {
      node.textContent = text;
    }
    return node;
  };

  const nav = el('nav', { class: 'bar', 'aria-label': 'Games' });
  const wrap = el('div', { class: 'wrap' });
  wrap.append(el('a', { class: 'back', href: '/' }, '← Game list'));
  const all = el('a', { class: 'all', href: base.pathname }, 'All games');
  if (onIndex) {
    all.setAttribute('aria-current', 'page');
  }
  wrap.append(all, el('span', { class: 'spacer' }));

  const menu = el('details');
  menu.append(el('summary', {}, 'Games'));
  const panel = el('div', { class: 'panel' });
  for (const [title, games] of groups) {
    panel.append(el('p', {}, title));
    for (const [slug, name] of games) {
      const link = el('a', { href: base.pathname + slug + '/' }, name);
      if (slug === current) {
        link.setAttribute('aria-current', 'page');
      }
      panel.append(link);
    }
  }
  menu.append(panel);
  wrap.append(menu);
  nav.append(wrap);
  root.append(style, nav);

  // Close the menu on a click outside it, and on Escape.
  document.addEventListener('click', (event) => {
    if (menu.open && !event.composedPath().includes(menu)) {
      menu.open = false;
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menu.open) {
      menu.open = false;
      menu.querySelector('summary').focus();
    }
  });

  // The header's font comes from the site's own font stylesheet, for a page that doesn't load it already. Nothing is
  // fetched from another site.
  const fonts = new URL('fonts/fonts.css', base).href;
  if (![...document.querySelectorAll('link[rel="stylesheet"]')].some((link) => link.href === fonts)) {
    document.head.append(el('link', { rel: 'stylesheet', href: fonts }));
  }

  script.after(host);
})();
