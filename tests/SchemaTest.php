<?php

declare(strict_types=1);

use GamesList\Data\Row;
use GamesList\Schema;

final class SchemaTest extends TestCase
{
    private const string UPGRADE_DB = 'gameslist_upgrade_test';
    private const string FRESH_DB = 'gameslist_fresh_test';

    private function schemaFile(): string
    {
        return dirname(__DIR__) . '/database/schema.sql';
    }

    /** A fresh database, empty. */
    private function emptyDatabase(string $name): PDO
    {
        $server = $this->database();
        $server->exec("DROP DATABASE IF EXISTS `{$name}`");
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return $this->connection($name);
    }

    /** @return array<string, array{type: string, nullable: string}> */
    private function columns(PDO $pdo): array
    {
        $rows = $pdo->query("SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'games'");
        $columns = [];
        foreach ($rows === false ? [] : $rows->fetchAll() as $row) {
            if (is_array($row)) {
                $columns[strtolower(Row::string($row, 'name'))] = ['type' => strtolower(Row::string($row, 'type')), 'nullable' => Row::string($row, 'nullable')];
            }
        }
        return $columns;
    }

    private function scalar(PDO $pdo, string $sql): int
    {
        $result = $pdo->query($sql);
        return $result === false ? -1 : (int) $result->fetchColumn();
    }

    public function testAFreshInstallHasTheIconColumns(): void
    {
        $pdo = $this->emptyDatabase(self::FRESH_DB);
        Schema::install($pdo, $this->schemaFile());
        $columns = $this->columns($pdo);
        foreach (array_keys(Schema::ADDED_COLUMNS) as $name) {
            $this->assertTrue(isset($columns[$name]), "schema.sql has the column {$name}");
        }
        Schema::install($pdo, $this->schemaFile());
        $this->assertSame($columns, $this->columns($pdo), 'running it again changes nothing');
    }

    public function testAnInstallAddsTheColumnsToAnEarlierTableAndKeepsItsRows(): void
    {
        $pdo = $this->emptyDatabase(self::UPGRADE_DB);
        // The table as the first version made it: no icon columns.
        $pdo->exec('CREATE TABLE games (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            url VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            engine_key VARCHAR(40) NOT NULL, engine_name VARCHAR(80) NOT NULL,
            game_key VARCHAR(40) NULL, game_name VARCHAR(80) NULL, lang VARCHAR(8) NOT NULL, signup_open TINYINT(1) NOT NULL,
            round_starts_at BIGINT UNSIGNED NULL, listing MEDIUMTEXT NOT NULL, joined_at BIGINT UNSIGNED NOT NULL,
            checked_at BIGINT UNSIGNED NOT NULL, attempted_at BIGINT UNSIGNED NOT NULL, first_failed_at BIGINT UNSIGNED NULL,
            last_error VARCHAR(255) NULL, PRIMARY KEY (id), UNIQUE KEY games_url (url), KEY games_engine (engine_key, game_key),
            KEY games_attempted (attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec("INSERT INTO games (url, engine_key, engine_name, lang, signup_open, listing, joined_at, checked_at, attempted_at)
            VALUES ('https://old.example.org', 'realmforge', 'RealmForge', 'en', 1, '{}', 1, 1, 1)");
        $this->assertSame(false, isset($this->columns($pdo)['icon_src']), 'the old table has no icon columns');

        Schema::install($pdo, $this->schemaFile());
        $columns = $this->columns($pdo);
        foreach (array_keys(Schema::ADDED_COLUMNS) as $name) {
            $this->assertTrue(isset($columns[$name]), "the column {$name} was added");
        }
        $this->assertSame(1, $this->scalar($pdo, 'SELECT COUNT(*) FROM games'), 'the row is still there');
        $this->assertSame(0, $this->scalar($pdo, 'SELECT COUNT(*) FROM games WHERE icon_src IS NOT NULL OR icon_hash IS NOT NULL'), 'with no icon');
        Schema::install($pdo, $this->schemaFile());
        $this->assertSame($columns, $this->columns($pdo), 'and running it again changes nothing');
    }

    public function testTheAddedColumnsAreTheSameWhetherCreatedOrAdded(): void
    {
        $fresh = $this->emptyDatabase(self::FRESH_DB);
        Schema::install($fresh, $this->schemaFile());
        $upgraded = $this->emptyDatabase(self::UPGRADE_DB);
        $upgraded->exec('CREATE TABLE games (id INT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB');
        Schema::install($upgraded, $this->schemaFile());
        $this->assertSame(array_intersect_key($this->columns($fresh), Schema::ADDED_COLUMNS), array_intersect_key($this->columns($upgraded), Schema::ADDED_COLUMNS), 'schema.sql and Schema::ADDED_COLUMNS agree');
    }

    public function testCleanUp(): void
    {
        $server = $this->database();
        $server->exec('DROP DATABASE IF EXISTS `' . self::UPGRADE_DB . '`');
        $server->exec('DROP DATABASE IF EXISTS `' . self::FRESH_DB . '`');
        $this->assertSame(0, $this->scalar($server, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('" . self::UPGRADE_DB . "', '" . self::FRESH_DB . "')"), 'both are dropped');
    }
}
