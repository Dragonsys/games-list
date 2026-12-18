<?php

declare(strict_types=1);

namespace GamesList;

use PDO;

/**
 * Creates the tables from database/schema.sql, and adds to a `games` table made by an earlier version the columns it
 * lacks (`CREATE TABLE IF NOT EXISTS` leaves an existing table alone).
 */
final class Schema
{
    /**
     * Columns added to `games` after its first version: name => definition, the same as in schema.sql.
     *
     * @var array<string, string>
     */
    public const array ADDED_COLUMNS = [
        'icon_src' => 'VARCHAR(255) NULL',
        'icon_etag' => 'VARCHAR(255) NULL',
        'icon_modified' => 'VARCHAR(64) NULL',
        'icon_hash' => 'CHAR(64) CHARACTER SET ascii NULL',
        'icon_checked_at' => 'BIGINT UNSIGNED NULL',
        'icon_error' => 'VARCHAR(255) NULL',
    ];

    public static function install(PDO $pdo, string $file): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        foreach (self::statements($sql) as $statement) {
            $pdo->exec($statement);
        }
        self::addMissingColumns($pdo);
    }

    private static function addMissingColumns(PDO $pdo): void
    {
        $present = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'games'");
        $have = array_map(static fn(mixed $name): string => is_string($name) ? strtolower($name) : '', $present === false ? [] : $present->fetchAll(PDO::FETCH_COLUMN));
        foreach (self::ADDED_COLUMNS as $name => $definition) {
            if (!in_array($name, $have, true)) {
                $pdo->exec("ALTER TABLE games ADD COLUMN {$name} {$definition}");
            }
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
