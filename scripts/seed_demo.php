<?php

declare(strict_types=1);

/*
 * Puts a handful of demo games straight into the database, so the pages can be looked at without real games (the
 * reader refuses anything but real https hosts). Safe to run again: it replaces its own games. The hourly check removes
 * them, since nothing answers at their addresses, so do not run it on a live list.
 *
 *   php scripts/seed_demo.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Db;
use GamesList\Listing\ListingValidator;

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$store = new GameStore(Db::connect(Config::load($root)));
$validator = new ListingValidator();
$now = time();
$iso = static fn(int $offset): string => gmdate('Y-m-d\TH:i:s\Z', $now + $offset);
$day = 86400;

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
            'language' => 'en', 'engine' => ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.4.0'],
            'signup_open' => true, 'players' => 31, 'active_players' => 9,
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
            'players' => 12, 'active_players' => 3,
            'round' => ['name' => 'Spring', 'starts_at' => $iso(-20 * $day), 'ends_at' => $iso(10 * $day)],
            'updated_at' => $iso(-20 * $day),
        ],
        'failedFor' => 1 * $day,
    ],
    [
        'listing' => [
            'url' => 'https://xss.demo.example', 'name' => 'Escaping <b>check</b> & "quotes"',
            'description' => 'Plain text only: <script>alert(1)</script> is shown as text, never run.',
            'language' => 'en', 'engine' => ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.4.0'],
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
    $listing = $validator->validate(['format' => 1] + $entry['listing'], $url);
    $store->save($listing, $now - 3600);
    if ($entry['failedFor'] !== null) {
        $store->markFailure($url, 'The game did not answer within 10 seconds.', $now - $entry['failedFor']);
    }
}
echo count($demo), " demo games are in the list.\n";
