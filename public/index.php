<?php

declare(strict_types=1);

use GamesList\Checker;
use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Data\RateLimiter;
use GamesList\Db;
use GamesList\Http\Request;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingReader;
use GamesList\Look\Looks;
use GamesList\Tables;
use GamesList\Web\App;

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$config = Config::load($root);
try {
    $pdo = Db::connect($config);
} catch (PDOException $e) {
    error_log('Games list: no database: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "The list is not available right now. Please try again later.\n";
    exit;
}

$clock = static fn(): int => time();
$tables = Tables::fromConfig($config);
$store = new GameStore($pdo, $tables);
$reader = ListingReader::standard();
$icons = Icons::standard($root, $config->int('icon_recheck_days'));
$app = new App(
    $store,
    $reader,
    new Looks($root . '/looks'),
    new RateLimiter($pdo, $tables, $config->int('rate_limit.window'), $config->int('rate_limit.max')),
    new Checker($store, $reader, $icons, $clock, $config->int('remove_after_days') * 86400),
    $icons,
    $clock,
    $config,
);
$request = Request::fromGlobals($config->string('client_ip_header'));
$app->handle($request)->send($request->method === 'HEAD');
