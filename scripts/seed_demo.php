<?php

declare(strict_types=1);

/*
 * Puts a handful of demo games straight into the database, so the pages can be looked at without real games (the
 * reader refuses anything but real https hosts). Safe to run again: it replaces its own games. The hourly check removes
 * them, since nothing answers at their addresses, so do not run it on a live list.
 *
 * Four of the games get a stored icon without any network access: one is the site's own icon file, the others are
 * plain coloured squares with a letter, generated here as placeholders for reviewing the layout (not artwork). They go
 * to storage/icons like real ones.
 *
 *   php scripts/seed_demo.php
 *   php scripts/seed_demo.php --many
 *
 * With `--many` it adds 60 more plain games with made-up names, enough to fill three pages at the default page size and
 * to try the paging links. Running it again replaces them.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Db;
use GamesList\Icon\IconImage;
use GamesList\Icon\IconState;
use GamesList\Icon\IconStore;
use GamesList\Listing\ListingValidator;
use GamesList\Tables;

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$config = Config::load($root);
$store = new GameStore(Db::connect($config), Tables::fromConfig($config));
$iconStore = new IconStore($root . '/storage/icons');
$validator = new ListingValidator();
$now = time();
$iso = static fn(int $offset): string => gmdate('Y-m-d\TH:i:s\Z', $now + $offset);
$day = 86400;

/**
 * A placeholder icon: a coloured square with a letter, drawn small and scaled up, as a 64x64 PNG.
 */
$placeholder = static function (string $letter, int $red, int $green, int $blue): string {
    $small = imagecreatetruecolor(16, 16);
    if ($small === false) {
        throw new RuntimeException('GD cannot make an image.');
    }
    imagefill($small, 0, 0, (int) imagecolorallocate($small, $red & 255, $green & 255, $blue & 255));
    imagerectangle($small, 0, 0, 15, 15, (int) imagecolorallocate($small, 255, 255, 255));
    imagechar($small, 3, 4, 1, $letter, (int) imagecolorallocate($small, 255, 255, 255));
    $big = imagecreatetruecolor(64, 64);
    if ($big === false) {
        throw new RuntimeException('GD cannot make an image.');
    }
    imagecopyresized($big, $small, 0, 0, 0, 0, 64, 64, 16, 16);
    ob_start();
    imagepng($big);
    return (string) ob_get_clean();
};

/** @var array<string, string> $icons The icon of each demo game by its address (PNG bytes). */
$icons = [
    'https://baronies.demo.example' => IconImage::toPng((string) file_get_contents($root . '/public/assets/icon-32.png')),
    'https://stars.demo.example/play' => $placeholder('S', 30, 60, 140),
    'https://shires.demo.example' => $placeholder('G', 30, 110, 50),
    'https://glass.demo.example' => $placeholder('F', 110, 40, 130),
];

/** @var list<array{listing: array<string, mixed>, failedFor: int|null}> $demo */
$demo = [
    [
        'listing' => [
            'url' => 'https://baronies.demo.example', 'name' => 'Ashen Baronies at Dragonroost',
            'description' => "A fast post-apocalyptic round: 30 days, new players welcome.\nTurns come every 10 minutes.",
            'language' => 'en', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'],
            'game' => ['key' => 'baronies', 'name' => 'Ashen Baronies', 'family' => 'empire'], 'signup_open' => true,
            'players' => 42, 'active_players' => 17,
            'round' => ['name' => 'Round 3', 'starts_at' => $iso(-3 * $day), 'ends_at' => $iso(27 * $day)],
            'updated_at' => $iso(-3 * $day), 'extra' => ['Turns a day' => '144', 'Resets' => 'Every 30 days'],
        ],
        'failedFor' => null,
    ],
    [
        'listing' => [
            'url' => 'https://stars.demo.example/play', 'name' => 'Sovereign Stars: Open Cluster',
            'description' => 'A slow space-empire round for people who like to plan. Sign-up closes after day 7.',
            'language' => 'en-GB', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'],
            'game' => ['key' => 'sovereign', 'name' => 'Sovereign Stars', 'family' => 'empire'], 'signup_open' => false,
            'players' => 120, 'active_players' => 88,
            'round' => ['name' => 'Round 1', 'starts_at' => $iso(-10 * $day), 'ends_at' => $iso(50 * $day)],
            'updated_at' => $iso(-10 * $day),
        ],
        'failedFor' => null,
    ],
    [
        'listing' => [
            'url' => 'https://shires.demo.example', 'name' => 'Grafschaften von Arcady',
            'description' => 'Mittelalterliche Grafschaften, eine Aktion pro Spieltag. Neue Spieler sind willkommen.',
            'language' => 'de-AT', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'],
            'game' => ['key' => 'shires', 'name' => 'Shires of Arcady', 'family' => 'empire'], 'signup_open' => true,
            'players' => null, 'active_players' => null,
            'round' => ['starts_at' => $iso(2 * $day), 'ends_at' => null],
            'updated_at' => $iso(-1 * $day), 'extra' => ['Actions a day' => '1'],
        ],
        'failedFor' => null,
    ],
    [
        'listing' => [
            'url' => 'https://blitz.demo.example', 'name' => 'Blitz Traders',
            'description' => 'Space trading with the fast rules: everything is faster, and the galaxy resets every week.',
            'language' => 'en', 'engine' => ['key' => 'bnt', 'name' => 'bnt-enhanced', 'version' => '2.4.0'],
            'signup_open' => true, 'players' => null, 'active_players' => 9,
            'updated_at' => $iso(-20 * $day), 'extra' => ['Reset' => 'Weekly, Sunday 00:00 UTC'],
        ],
        'failedFor' => null,
    ],
    [
        'listing' => [
            'url' => 'https://glass.demo.example', 'name' => 'The Glass Falcon: Spring Hunt',
            'description' => 'Fantasy counties with races, spells and a daily prize. This server has been away for a day.',
            'language' => 'fr', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.4.2'],
            'game' => ['key' => 'glassfalcon', 'name' => 'The Glass Falcon', 'family' => 'empire'], 'signup_open' => true,
            'players' => 12, 'active_players' => null,
            'round' => ['name' => 'Spring', 'starts_at' => $iso(-20 * $day), 'ends_at' => $iso(10 * $day)],
            'updated_at' => $iso(-20 * $day),
        ],
        'failedFor' => 1 * $day,
    ],
    [
        'listing' => [
            'url' => 'https://greendragon.demo.example', 'name' => 'The Green Dragon Inn',
            'description' => 'A friendly fantasy realm: fight in the forest, train with your master and face the dragon.',
            'language' => 'en', 'engine' => ['key' => 'logd', 'name' => 'Legend of the Green Dragon', 'version' => '1.9.0'],
            'signup_open' => true, 'players' => 48, 'active_players' => 11,
            'updated_at' => $iso(-15 * $day), 'extra' => ['Game days a day' => '6', 'Forest fights a day' => '10'],
        ],
        'failedFor' => null,
    ],
    [
        'listing' => [
            'url' => 'https://xss.demo.example', 'name' => 'Escaping <b>check</b> & "quotes"',
            'description' => 'Plain text only: <script>alert(1)</script> is shown as text, never run.',
            'language' => 'en', 'engine' => ['key' => 'bnt', 'name' => 'bnt-enhanced', 'version' => '2.4.0'],
            'signup_open' => false, 'players' => 0, 'active_players' => 0,
            'updated_at' => $iso(-30 * $day), 'extra' => ['<i>Fact</i>' => '<img src=x onerror=alert(1)>'],
        ],
        'failedFor' => null,
    ],
];

foreach ($demo as $entry) {
    $url = $entry['listing']['url'];
    assert(is_string($url));
    $store->delete($url);
    $iconStore->delete($url);
    if (isset($icons[$url])) {
        $entry['listing']['icon'] = $url . '/icon.png';
    }
    $listing = $validator->validate(['format' => 1] + $entry['listing'], $url);
    $store->save($listing, $now - 3600);
    if (isset($icons[$url])) {
        $iconStore->write($url, $icons[$url]);
        $store->setIcon($url, new IconState($url . '/icon.png', null, null, hash('sha256', $icons[$url]), $now - 3600, null));
    }
    if ($entry['failedFor'] !== null) {
        $store->markFailure($url, 'The game did not answer within 10 seconds.', $now - $entry['failedFor']);
    }
}
$total = count($demo);

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
if (in_array('--many', $arguments, true)) {
    $adjectives = ['Amber', 'Briar', 'Cinder', 'Dusk', 'Ember', 'Frost', 'Gale', 'Hollow', 'Iron', 'Juniper'];
    $places = ['Reach', 'Crossing', 'March', 'Vale', 'Harbour', 'Spire'];
    $games = [
        ['baronies', 'Ashen Baronies'], ['sovereign', 'Sovereign Stars'], ['shires', 'Shires of Arcady'], ['glassfalcon', 'The Glass Falcon'],
    ];
    $languages = ['en', 'en', 'de', 'fr', 'es', 'en-GB'];
    for ($i = 0; $i < 60; $i++) {
        $url = sprintf('https://many-%02d.demo.example', $i + 1);
        $name = $adjectives[$i % count($adjectives)] . ' ' . $places[intdiv($i, count($adjectives)) % count($places)];
        $players = 10 + ($i * 7) % 90;
        $listing = [
            'url' => $url, 'name' => $name,
            'description' => 'A demo game to fill the list, so the page links have something to show.',
            'language' => $languages[$i % count($languages)], 'signup_open' => $i % 3 !== 0,
            'players' => $players, 'active_players' => min($players, ($i * 5) % 40),
            'updated_at' => $iso(-($i % 9) * $day),
        ];
        if ($i % 4 === 3) {
            // Every fourth game is another engine's, with no game of its own.
            $listing['engine'] = ['key' => 'bnt', 'name' => 'bnt-enhanced', 'version' => '2.4.0'];
        } else {
            [$key, $title] = $games[$i % count($games)];
            $listing['engine'] = ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'];
            $listing['game'] = ['key' => $key, 'name' => $title, 'family' => 'empire'];
            $listing['round'] = ['name' => 'Round ' . (1 + $i % 5), 'starts_at' => $iso(-$i * $day), 'ends_at' => $iso((30 - $i % 30) * $day)];
        }
        $store->delete($url);
        $store->save($validator->validate(['format' => 1] + $listing, $url), $now - 3600 - $i * 60);
    }
    $total += 60;
}
echo $total, " demo games are in the list.\n";
