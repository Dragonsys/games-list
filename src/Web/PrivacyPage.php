<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Config;

/**
 * `/privacy`: what the list collects from visitors and from games, and how long it keeps it. The numbers come from the
 * configuration, so the page stays true when they change.
 */
final class PrivacyPage
{
    public const string UPDATED = '2026-12-29';

    public static function body(Config $config): string
    {
        $window = max(1, intdiv($config->int('rate_limit.window'), 60));
        $kept = 2 * $window;
        $days = $config->int('remove_after_days');
        $dayWord = $days === 1 ? 'day' : 'days';

        return '<section class="privacy">' . "\n"
            . '<p>This page covers the list at games.dragonsys.org, ' . Html::e(HomeText::fromConfig($config)->title) . ': what it collects, why, and how long it keeps it. '
            . 'The list is run by <a href="https://dragonsys.org">Dragonsys.org</a>. Last updated ' . self::UPDATED . '.</p>' . "\n"

            . "<h2>Visiting the list</h2>\n"
            . '<p>Reading the list needs no account and sets no cookie. The pages load nothing from other sites: no '
            . 'analytics, no advertising, no tracking, no fonts or scripts from elsewhere. Every picture, including '
            . 'each game\'s icon, is served by the list itself, so a game never learns that you looked at it here. A '
            . 'game\'s name is a plain link: if you follow it, that game\'s server sees your visit and learns that you '
            . 'came from games.dragonsys.org.</p>' . "\n"

            . "<h2>Adding or removing a game</h2>\n"
            . '<p>The form for adding a game sets one cookie, <code>gl_csrf</code>. It holds a random token that '
            . 'protects the form from being sent by another site. It is sent only to <code>/join</code>, cannot be read by '
            . 'scripts, and expires after one hour. Removing a game sets no cookie.</p>' . "\n"
            . '<p>Both forms take only a game\'s address. The list does not ask for your name, email address or any '
            . 'other detail about you.</p>' . "\n"

            . "<h2>Limiting requests</h2>\n"
            . '<p>Adding, removing, registering or unregistering a game makes the list read that game\'s server. So that '
            . 'nobody can use the list to send many requests, it counts these actions per visitor in windows of '
            . $window . ' minutes. For this it stores a SHA-256 hash of your IP address (for IPv6, of its first half) '
            . 'instead of the address itself, with a count. The hourly check deletes each count once it is more than '
            . $kept . ' minutes old.</p>' . "\n"

            . "<h2>What the list stores about games</h2>\n"
            . '<p>The list stores what each game publishes in its public listing file '
            . '(<code>/.well-known/game-listing.json</code>): its address, names, description, language, round dates, '
            . 'sign-up status, any facts the listing adds and, if the game shares them, player counts. It also stores a copy of the game\'s icon and the result of each '
            . 'hourly read. A listing never names players or admins. A game leaves the list when its admin removes it, '
            . 'or after ' . $days . ' ' . $dayWord . ' of failed reads; its entry and icon are then deleted.</p>' . "\n"

            . "<h2>The wiki</h2>\n"
            . '<p>The wiki at <a href="/wiki/">games.dragonsys.org/wiki/</a> is separate software (MediaWiki) that runs on this '
            . 'site and in the same database. Reading it needs no account and, as with the list, loads nothing from other '
            . 'sites. Only approved editors have accounts: there is no public sign-up, and the wiki sends no email.</p>' . "\n"
            . '<p>Signing in sets cookies that keep an editor signed in: a session cookie, and a longer-lived one if the '
            . 'editor ticks "keep me logged in". Edits are public. Each shows the editor\'s user name and the time, and stays '
            . 'in the page\'s history. MediaWiki also keeps the IP address of each edit in its recent-changes data for about '
            . '90 days. The wiki never shows it, and only someone with access to the database could look it up. Uploaded '
            . 'images are public.</p>' . "\n"

            . "<h2>Server logs</h2>\n"
            . '<p>Like most websites, the server that hosts the list keeps standard access logs (IP address, time, page '
            . 'asked for and browser name) for security and to fix problems. They are kept by the hosting provider for '
            . 'a limited time and are not used to follow visitors.</p>' . "\n"

            . "<h2>Sharing</h2>\n"
            . '<p>Nothing the list stores is sold or shared. The list itself, and its JSON feed, show only what games '
            . 'publish about themselves.</p>' . "\n"

            . "<h2>Questions</h2>\n"
            . '<p>For questions about this policy or to ask about your data, open an issue at '
            . '<a href="https://github.com/Dragonsys/games-list/issues">github.com/Dragonsys/games-list</a> or contact '
            . '<a href="https://dragonsys.org">Dragonsys.org</a>. If this policy changes, this page shows the new date.</p>' . "\n"
            . '</section>';
    }
}
