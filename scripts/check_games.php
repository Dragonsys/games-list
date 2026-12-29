<?php

declare(strict_types=1);

/*
 * The check job: reads every listed game, the one read longest ago first. Run it about once an hour (docs/INSTALL.md).
 * Prints a line for each game that was removed or did not answer, and a summary line.
 *
 *   php scripts/check_games.php               reads every game
 *   php scripts/check_games.php --budget=25   starts no new read after 25 seconds; the rest wait for the next run
 *
 * The same check can be started over HTTP with POST /cron/check (see docs/INSTALL.md).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use GamesList\Checker;
use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Data\RateLimiter;
use GamesList\Db;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingReader;
use GamesList\Tables;

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$budget = null;
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
foreach (array_slice($arguments, 1) as $argument) {
    if (preg_match('/^--budget=(\d{1,5})$/D', $argument, $m) !== 1) {
        fwrite(STDERR, "Usage: php scripts/check_games.php [--budget=SECONDS]\n");
        exit(2);
    }
    $budget = (int) $m[1];
}

$config = Config::load($root);
$pdo = Db::connect($config);
$tables = Tables::fromConfig($config);
$checker = new Checker(new GameStore($pdo, $tables), ListingReader::standard(), Icons::standard($root, $config->int('icon_recheck_days')), static fn(): int => time(), $config->int('remove_after_days') * 86400);
$summary = $checker->run($budget);
if ($summary === null) {
    echo "A check is already running.\n";
    exit(0);
}
(new RateLimiter($pdo, $tables, $config->int('rate_limit.window'), $config->int('rate_limit.max')))->purge(time());
foreach ($summary->notes as $note) {
    echo $note, "\n";
}
echo $summary->line(), "\n";
