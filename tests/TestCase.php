<?php

declare(strict_types=1);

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

    protected function assertTrue(bool $condition, string $what): void
    {
        if (!$condition) {
            throw new RuntimeException($what);
        }
    }

    /** A connection to the test database from the GL_TEST_DB_* variables, or a skip when they are not set. */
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
}
