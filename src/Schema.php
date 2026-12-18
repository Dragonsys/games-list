<?php

declare(strict_types=1);

namespace GamesList;

use PDO;

/** Creates the tables from database/schema.sql. */
final class Schema
{
    public static function install(PDO $pdo, string $file): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        foreach (self::statements($sql) as $statement) {
            $pdo->exec($statement);
        }
    }

    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $lines = array_filter(explode("\n", $sql), static fn(string $line): bool => !str_starts_with(ltrim($line), '--'));
        $statements = array_map('trim', explode(';', implode("\n", $lines)));
        return array_values(array_filter($statements, static fn(string $s): bool => $s !== ''));
    }
}
