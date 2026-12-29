<?php

declare(strict_types=1);

use GamesList\Db;
use GamesList\Schema;
use GamesList\Tables;

/** A test that cannot run here, such as a database test with no database. */
final class SkippedTest extends RuntimeException
{
}

/** The checks every test class shares. */
abstract class TestCase
{
    protected function assertSame(mixed $expected, mixed $actual, string $what = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected ' . var_export($expected, true)
                . ', got ' . var_export($actual, true));
        }
    }

    /** @phpstan-assert true $condition */
    protected function assertTrue(bool $condition, string $what): void
    {
        if (!$condition) {
            throw new RuntimeException($what);
        }
    }

    protected function assertContains(string $needle, string $haystack, string $what = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected to find ' . var_export($needle, true)
                . ' in ' . var_export(mb_substr($haystack, 0, 600), true));
        }
    }

    protected function assertNotContains(string $needle, string $haystack, string $what = ''): void
    {
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected not to find ' . var_export($needle, true));
        }
    }

    /** Runs the work and expects it to throw `$class` with `$fragment` in its message. */
    protected function assertThrows(Closure $work, string $class, string $fragment, string $what = ''): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            if (!$e instanceof $class) {
                throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected ' . $class . ', got ' . $e::class . ': ' . $e->getMessage());
            }
            if (!str_contains($e->getMessage(), $fragment)) {
                throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected the message to contain ' . var_export($fragment, true)
                    . ', got ' . var_export($e->getMessage(), true));
            }
            return;
        }
        throw new RuntimeException(($what !== '' ? $what . ': ' : '') . 'expected ' . $class . ' to be thrown');
    }

    /** @var list<string> */
    private array $trees = [];

    public function __destruct()
    {
        foreach ($this->trees as $tree) {
            $this->removeTree($tree);
        }
    }

    /**
     * A folder of files in the temporary folder, removed when the test class is done.
     *
     * @param array<string, string> $files path below the folder => contents
     */
    protected function tempTree(array $files): string
    {
        $root = sys_get_temp_dir() . '/gl_test_' . bin2hex(random_bytes(6));
        mkdir($root . '/.keep', 0777, true);
        $this->trees[] = $root;
        foreach ($files as $path => $contents) {
            if (!is_dir(dirname($root . '/' . $path))) {
                mkdir(dirname($root . '/' . $path), 0777, true);
            }
            file_put_contents($root . '/' . $path, $contents);
        }
        return $root;
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            is_dir($path) && !is_link($path) ? $this->removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }

    /** A connection to the test server from the GL_TEST_DB_* variables, or a skip when they are not set. */
    protected function database(): PDO
    {
        $host = getenv('GL_TEST_DB_HOST');
        if ($host === false || $host === '') {
            throw new SkippedTest('no database: set GL_TEST_DB_HOST, GL_TEST_DB_PORT, GL_TEST_DB_USER and GL_TEST_DB_PASS');
        }
        $port = (int) (getenv('GL_TEST_DB_PORT') ?: '3306');
        return new PDO("mysql:host={$host};port={$port};charset=utf8mb4", (string) getenv('GL_TEST_DB_USER'),
            (string) getenv('GL_TEST_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** The names the list's tables have in the test database: the default prefix, as in a normal install. */
    protected function tables(): Tables
    {
        return new Tables(Tables::DEFAULT_PREFIX);
    }

    /**
     * A connection to the list's own test database (`GL_TEST_DB_NAME`, `gameslist_test` unless set): it is created
     * when needed, and has the real schema with every table empty.
     */
    protected function listDatabase(): PDO
    {
        $name = getenv('GL_TEST_DB_NAME') ?: 'gameslist_test';
        $server = $this->database();
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo = $this->connection($name);
        Schema::install($pdo, dirname(__DIR__) . '/database/schema.sql', $this->tables());
        $pdo->exec('TRUNCATE TABLE ' . $this->tables()->games());
        $pdo->exec('TRUNCATE TABLE ' . $this->tables()->rateLimits());
        return $pdo;
    }

    /** Another connection to the list's test database (for the tests of the lock). */
    protected function connection(string $name = ''): PDO
    {
        $name = $name !== '' ? $name : (getenv('GL_TEST_DB_NAME') ?: 'gameslist_test');
        $host = (string) getenv('GL_TEST_DB_HOST');
        $port = (int) (getenv('GL_TEST_DB_PORT') ?: '3306');
        return Db::options(new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", (string) getenv('GL_TEST_DB_USER'), (string) getenv('GL_TEST_DB_PASS')));
    }
}
