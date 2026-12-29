<?php

declare(strict_types=1);

/*
 * Creates the tables, with the db.prefix setting in front of their names (safe to run again). Tables an earlier version
 * made with no prefix are renamed first, so no listing is lost.
 *
 *   php scripts/install.php             the database in config/local.php must exist
 *   php scripts/install.php --create    creates the database too (needs the right to; not on most shared hosting)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use GamesList\Config;
use GamesList\Db;
use GamesList\Schema;
use GamesList\Tables;

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$config = Config::load($root);
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
if (in_array('--create', $arguments, true)) {
    $name = $config->string('db.name');
    if (preg_match('/^[A-Za-z0-9_]{1,64}$/D', $name) !== 1) {
        fwrite(STDERR, "The database name may only have letters, digits and underscores.\n");
        exit(1);
    }
    Db::connect($config, false)->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}
try {
    $tables = Tables::fromConfig($config);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
Schema::install(Db::connect($config), $root . '/database/schema.sql', $tables);
echo "The tables are in place.\n";
