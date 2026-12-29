<?php

declare(strict_types=1);

namespace GamesList;

use PDO;

/**
 * Creates the tables from database/schema.sql, under the configured prefix. An earlier version used no prefix, so a
 * table of that kind is renamed first, and a `games` table made by an earlier version gets the columns it lacks
 * (`CREATE TABLE IF NOT EXISTS` leaves an existing table alone). Running it again changes nothing.
 */
final class Schema
{
    /** What schema.sql writes in front of each table name, for the install to replace with the configured prefix. */
    public const string PLACEHOLDER = '{prefix}';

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

    public static function install(PDO $pdo, string $file, Tables $tables): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        self::renameUnprefixed($pdo, $tables);
        // The prefix has been checked to hold only letters, digits and underscores, so it is safe in a table name.
        foreach (self::statements(str_replace(self::PLACEHOLDER, $tables->prefix, $sql)) as $statement) {
            $pdo->exec($statement);
        }
        self::addMissingColumns($pdo, $tables->games());
    }

    /** Whether the open database has a table of this name. */
    private static function exists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name');
        $statement->execute(['name' => $table]);
        return (int) $statement->fetchColumn() > 0;
    }

    /**
     * Gives the tables an earlier version made, with no prefix, their prefixed names, so no listing is lost. A table is
     * left alone when the prefixed one is there already (the upgrade was done, or the list has been used since).
     */
    private static function renameUnprefixed(PDO $pdo, Tables $tables): void
    {
        if ($tables->prefix === '') {
            return;
        }
        foreach ($tables->all() as $old => $new) {
            if (self::exists($pdo, $old) && !self::exists($pdo, $new)) {
                $pdo->exec("RENAME TABLE `{$old}` TO `{$new}`");
            }
        }
    }

    private static function addMissingColumns(PDO $pdo, string $table): void
    {
        $present = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name');
        $present->execute(['name' => $table]);
        $have = array_map(static fn(mixed $name): string => is_string($name) ? strtolower($name) : '', $present->fetchAll(PDO::FETCH_COLUMN));
        foreach (self::ADDED_COLUMNS as $name => $definition) {
            if (!in_array($name, $have, true)) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN {$name} {$definition}");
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
