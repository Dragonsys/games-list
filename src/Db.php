<?php

declare(strict_types=1);

namespace GamesList;

use PDO;

/** The database connection. */
final class Db
{
    public static function connect(Config $config, bool $withDatabase = true): PDO
    {
        $dsn = 'mysql:host=' . $config->string('db.host') . ';port=' . $config->int('db.port') . ';charset=utf8mb4';
        if ($withDatabase) {
            $dsn .= ';dbname=' . $config->string('db.name');
        }
        return self::options(new PDO($dsn, $config->string('db.user'), $config->string('db.pass')));
    }

    /** Errors throw, rows come back as names, and the server (not PDO) prepares statements. */
    public static function options(PDO $pdo): PDO
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        return $pdo;
    }
}
