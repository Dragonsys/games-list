<?php

declare(strict_types=1);

use GamesList\Config;
use GamesList\Data\Row;
use GamesList\Schema;
use GamesList\Tables;

final class SchemaTest extends TestCase
{
    private const string UPGRADE_DB = 'gameslist_upgrade_test';
    private const string FRESH_DB = 'gameslist_fresh_test';

    /** The games table as the first version made it: no icon columns, and no prefix. */
    private const string OLD_GAMES = 'CREATE TABLE %s (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        url VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
        engine_key VARCHAR(40) NOT NULL, engine_name VARCHAR(80) NOT NULL,
        game_key VARCHAR(40) NULL, game_name VARCHAR(80) NULL, lang VARCHAR(8) NOT NULL, signup_open TINYINT(1) NOT NULL,
        round_starts_at BIGINT UNSIGNED NULL, listing MEDIUMTEXT NOT NULL, joined_at BIGINT UNSIGNED NOT NULL,
        checked_at BIGINT UNSIGNED NOT NULL, attempted_at BIGINT UNSIGNED NOT NULL, first_failed_at BIGINT UNSIGNED NULL,
        last_error VARCHAR(255) NULL, PRIMARY KEY (id), UNIQUE KEY games_url (url), KEY games_engine (engine_key, game_key),
        KEY games_attempted (attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    private const string OLD_RATE_LIMITS = 'CREATE TABLE %s (
        ip_hash CHAR(64) CHARACTER SET ascii NOT NULL, window_start BIGINT UNSIGNED NOT NULL, hits INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (ip_hash, window_start), KEY rate_limits_window (window_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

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
    private function columns(PDO $pdo, string $table = 'gl_games'): array
    {
        $rows = $pdo->prepare('SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name');
        $rows->execute(['name' => $table]);
        $columns = [];
        foreach ($rows->fetchAll() as $row) {
            if (is_array($row)) {
                $columns[strtolower(Row::string($row, 'name'))] = ['type' => strtolower(Row::string($row, 'type')), 'nullable' => Row::string($row, 'nullable')];
            }
        }
        return $columns;
    }

    /** The names of the tables in the open database, sorted. */
    private function tableNames(PDO $pdo): string
    {
        $rows = $pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME');
        return implode(',', $rows === false ? [] : array_map(static fn(mixed $name): string => is_string($name) ? $name : '', $rows->fetchAll(PDO::FETCH_COLUMN)));
    }

    private function scalar(PDO $pdo, string $sql): int
    {
        $result = $pdo->query($sql);
        return $result === false ? -1 : (int) $result->fetchColumn();
    }

    public function testThePrefixIsGlUnderscoreUnlessChanged(): void
    {
        /** @var array<string, mixed> $defaults */
        $defaults = require dirname(__DIR__) . '/config/config.php';
        $tables = Tables::fromConfig(Config::fromArray($defaults));
        $this->assertSame('gl_', $tables->prefix, 'config.php sets db.prefix to gl_');
        $this->assertSame('gl_', Tables::DEFAULT_PREFIX, 'the constant agrees');
        $this->assertSame('gl_games', $tables->games(), 'the games table');
        $this->assertSame('gl_rate_limits', $tables->rateLimits(), 'the rate limit table');
        $this->assertSame('wiki_games', Tables::fromConfig(Config::fromArray(['db' => ['prefix' => 'wiki_']]))->games(), 'a local setting wins');
        $this->assertSame('games', (new Tables(''))->games(), 'an empty prefix is allowed');
        $this->assertSame('Games2_x_rate_limits', (new Tables('Games2_x_'))->rateLimits(), 'letters, digits and underscores are allowed');
    }

    public function testABadPrefixIsRejected(): void
    {
        foreach (['gl-', 'gl ', 'gl_`', 'gl_; DROP TABLE x', 'gl.', "gl_\n", 'gl_é', str_repeat('a', 33)] as $bad) {
            $this->assertThrows(static fn(): Tables => new Tables($bad), InvalidArgumentException::class, 'db.prefix', var_export($bad, true));
        }
        $this->assertThrows(static fn(): Tables => Tables::fromConfig(Config::fromArray(['db' => ['prefix' => 'a-b']])), InvalidArgumentException::class, 'db.prefix', 'a bad setting');
        $this->assertThrows(static fn(): Tables => Tables::fromConfig(Config::fromArray(['db' => ['prefix' => 7]])), LogicException::class, 'db.prefix', 'a prefix that is not text');
    }

    public function testAFreshInstallCreatesThePrefixedTables(): void
    {
        $pdo = $this->emptyDatabase(self::FRESH_DB);
        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame('gl_games,gl_rate_limits', $this->tableNames($pdo), 'only the prefixed tables');
        $columns = $this->columns($pdo);
        foreach (array_keys(Schema::ADDED_COLUMNS) as $name) {
            $this->assertTrue(isset($columns[$name]), "schema.sql has the column {$name}");
        }
        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame($columns, $this->columns($pdo), 'running it again changes nothing');
        $this->assertSame('gl_games,gl_rate_limits', $this->tableNames($pdo), 'and adds no table');
    }

    public function testAnotherPrefixAndNoPrefixBothWork(): void
    {
        $pdo = $this->emptyDatabase(self::FRESH_DB);
        $pdo->exec('CREATE TABLE wiki_page (id INT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB');
        Schema::install($pdo, $this->schemaFile(), new Tables('gl2_'));
        Schema::install($pdo, $this->schemaFile(), new Tables(''));
        $this->assertSame('games,gl2_games,gl2_rate_limits,rate_limits,wiki_page', $this->tableNames($pdo), 'each set is its own, and the wiki table is left alone');
    }

    public function testAnInstallAddsTheColumnsToAnEarlierTableAndKeepsItsRows(): void
    {
        $pdo = $this->emptyDatabase(self::UPGRADE_DB);
        // The table as the first version made it: no icon columns, and (for now) no prefix.
        $pdo->exec(sprintf(self::OLD_GAMES, 'gl_games'));
        $pdo->exec("INSERT INTO gl_games (url, engine_key, engine_name, lang, signup_open, listing, joined_at, checked_at, attempted_at)
            VALUES ('https://old.example.org', 'realmforge', 'RealmForge', 'en', 1, '{}', 1, 1, 1)");
        $this->assertSame(false, isset($this->columns($pdo)['icon_src']), 'the old table has no icon columns');

        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $columns = $this->columns($pdo);
        foreach (array_keys(Schema::ADDED_COLUMNS) as $name) {
            $this->assertTrue(isset($columns[$name]), "the column {$name} was added");
        }
        $this->assertSame(1, $this->scalar($pdo, 'SELECT COUNT(*) FROM gl_games'), 'the row is still there');
        $this->assertSame(0, $this->scalar($pdo, 'SELECT COUNT(*) FROM gl_games WHERE icon_src IS NOT NULL OR icon_hash IS NOT NULL'), 'with no icon');
        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame($columns, $this->columns($pdo), 'and running it again changes nothing');
    }

    public function testAnInstallRenamesTheUnprefixedTablesAndKeepsTheirRows(): void
    {
        $pdo = $this->emptyDatabase(self::UPGRADE_DB);
        $pdo->exec(sprintf(self::OLD_GAMES, 'games'));
        $pdo->exec(sprintf(self::OLD_RATE_LIMITS, 'rate_limits'));
        $pdo->exec("INSERT INTO games (url, engine_key, engine_name, lang, signup_open, listing, joined_at, checked_at, attempted_at)
            VALUES ('https://one.example.org', 'realmforge', 'RealmForge', 'en', 1, '{}', 1, 1, 1),
                   ('https://two.example.org', 'bnt', 'bnt-enhanced', 'de', 0, '{}', 2, 2, 2)");
        $pdo->exec("INSERT INTO rate_limits (ip_hash, window_start, hits) VALUES ('" . str_repeat('a', 64) . "', 1800000000, 3)");

        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame('gl_games,gl_rate_limits', $this->tableNames($pdo), 'the old names are gone, not copied');
        $this->assertSame(2, $this->scalar($pdo, 'SELECT COUNT(*) FROM gl_games'), 'both games are kept');
        $this->assertSame(1, $this->scalar($pdo, "SELECT COUNT(*) FROM gl_games WHERE url = 'https://two.example.org' AND engine_key = 'bnt' AND lang = 'de'"), 'with their values');
        $this->assertSame(3, $this->scalar($pdo, 'SELECT hits FROM gl_rate_limits'), 'and the rate limit count');
        $columns = $this->columns($pdo);
        foreach (array_keys(Schema::ADDED_COLUMNS) as $name) {
            $this->assertTrue(isset($columns[$name]), "the renamed table got the column {$name}");
        }

        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame('gl_games,gl_rate_limits', $this->tableNames($pdo), 'a second run adds nothing');
        $this->assertSame(2, $this->scalar($pdo, 'SELECT COUNT(*) FROM gl_games'), 'and loses nothing');
        $this->assertSame($columns, $this->columns($pdo), 'or changes a column');
    }

    public function testAnUnprefixedTableIsLeftAloneWhenThePrefixedOneExists(): void
    {
        $pdo = $this->emptyDatabase(self::UPGRADE_DB);
        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $pdo->exec(sprintf(self::OLD_GAMES, 'games'));
        $pdo->exec("INSERT INTO games (url, engine_key, engine_name, lang, signup_open, listing, joined_at, checked_at, attempted_at)
            VALUES ('https://other.example.org', 'realmforge', 'RealmForge', 'en', 1, '{}', 1, 1, 1)");
        Schema::install($pdo, $this->schemaFile(), $this->tables());
        $this->assertSame(1, $this->scalar($pdo, 'SELECT COUNT(*) FROM games'), 'the unprefixed table is not touched');
        $this->assertSame(0, $this->scalar($pdo, 'SELECT COUNT(*) FROM gl_games'), 'and nothing is merged into the new one');
    }

    public function testNothingIsRenamedWithoutAPrefix(): void
    {
        $pdo = $this->emptyDatabase(self::UPGRADE_DB);
        $pdo->exec(sprintf(self::OLD_GAMES, 'games'));
        Schema::install($pdo, $this->schemaFile(), new Tables(''));
        $this->assertSame('games,rate_limits', $this->tableNames($pdo), 'the tables keep their plain names');
        $this->assertTrue(isset($this->columns($pdo, 'games')['icon_src']), 'and the games table still gets its new columns');
    }

    public function testTheAddedColumnsAreTheSameWhetherCreatedOrAdded(): void
    {
        $fresh = $this->emptyDatabase(self::FRESH_DB);
        Schema::install($fresh, $this->schemaFile(), $this->tables());
        $upgraded = $this->emptyDatabase(self::UPGRADE_DB);
        $upgraded->exec('CREATE TABLE gl_games (id INT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB');
        Schema::install($upgraded, $this->schemaFile(), $this->tables());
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
