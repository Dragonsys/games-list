<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Look\Look;
use GamesList\Version;

/** The shell of every page: the plain look, then the view's look on top of it. */
final class Layout
{
    public const string SITE_NAME = 'Dragonsys Games';

    /** @param bool $showHeading False keeps the heading in the page, with its space, for screen readers but hides it from the eye (a view whose logo already names it, or a home page set to hide it). */
    public static function page(string $heading, string $body, Look $look, bool $noindex = false, bool $showHeading = true): string
    {
        $title = $heading . ' - ' . self::SITE_NAME;
        $head = '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . ($noindex ? '<meta name="robots" content="noindex">' . "\n" : '')
            . '<title>' . Html::e($title) . '</title>' . "\n"
            . '<link rel="stylesheet" href="/assets/default.css?v=' . Html::e(Version::VALUE) . '">' . "\n";
        foreach ($look->styles as $style) {
            $head .= '<link rel="stylesheet" href="' . Html::e($style) . '">' . "\n";
        }
        if ($look->icon !== null) {
            $head .= '<link rel="icon" type="image/png" href="' . Html::e($look->icon) . '">' . "\n";
        } else {
            // The site's own icon (scripts/make_site_art.php), when the view's look brings none.
            $head .= '<link rel="icon" href="/favicon.ico" sizes="48x48">' . "\n"
                . '<link rel="icon" type="image/png" href="/assets/icon-32.png" sizes="32x32">' . "\n"
                . '<link rel="icon" type="image/png" href="/assets/icon-512.png" sizes="512x512">' . "\n";
        }
        $head .= '<link rel="apple-touch-icon" href="/assets/icon-180.png">' . "\n";
        $head .= '<link rel="alternate" type="application/json" href="/games.json" title="The list as JSON">' . "\n";

        $banner = $look->header === null ? '' : '<img class="look-header" src="' . Html::e($look->header) . '" alt="">';
        $logo = $look->logo === null
            ? '<a href="/"><img class="site-logo" src="/assets/logo.webp" srcset="/assets/logo.webp 1200w, /assets/logo-2x.webp 2000w" sizes="(min-width: 40rem) 24rem, 75vw" width="1200" height="400" alt="' . Html::e(self::SITE_NAME) . '"></a>'
            // A look's logo takes the site's place; the link keeps its name for screen readers, so the image says nothing.
            : '<a href="/" aria-label="' . Html::e(self::SITE_NAME) . '"><img class="site-logo look-logo" src="' . Html::e($look->logo) . '"'
                . ($look->logoWidth !== null && $look->logoHeight !== null ? ' width="' . $look->logoWidth . '" height="' . $look->logoHeight . '"' : '') . ' alt=""></a>';
        // A hidden heading has no icon beside it, since the icon would be left floating on its own. It keeps its space, though.
        $icon = $look->icon === null || !$showHeading ? '' : '<img class="look-icon" src="' . Html::e($look->icon) . '" alt="" width="32" height="32"> ';
        return "<!doctype html>\n<html lang=\"en\">\n<head>\n" . $head . "</head>\n<body>\n"
            . '<header class="site">' . $banner . "\n"
            . '<p class="site-name">' . $logo . '</p>' . "\n"
            . '<nav aria-label="Main"><a href="/">All games</a> <a href="/join">Add a game</a> <a href="/leave">Remove a game</a> <a href="/wiki/">Wiki</a> <a href="/games.json">JSON feed</a></nav>' . "\n"
            . '<h1' . ($showHeading ? '' : ' class="heading-hidden"') . '>' . $icon . Html::e($heading) . "</h1>\n</header>\n"
            . "<main>\n" . $body . "\n</main>\n"
            . '<footer class="site">'
            . '<p>The list reads each game\'s public listing file about once an hour and stores only what the listing gives.</p>'
            // The year the page is made, so the line never goes out of date.
            . '<p class="copyright">&copy; ' . gmdate('Y') . ' <a href="https://dragonsys.org">Dragonsys.org</a>. '
            . 'Version ' . Html::e(Version::VALUE) . '. '
            . '<a href="https://github.com/Dragonsys/games-list">Source</a>. '
            . '<a href="/privacy">Privacy policy</a>.</p>'
            . '</footer>' . "\n"
            . "</body>\n</html>\n";
    }
}
