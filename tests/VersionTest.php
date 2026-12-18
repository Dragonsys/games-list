<?php

declare(strict_types=1);

use GamesList\Version;

final class VersionTest extends TestCase
{
    public function testTheVersionFollowsSemanticVersioning(): void
    {
        $this->assertTrue(preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', Version::VALUE) === 1,
            'the version is MAJOR.MINOR.PATCH with an optional pre-release');
    }

    public function testTheTestDatabaseAnswers(): void
    {
        $result = $this->database()->query('SELECT 1');
        if ($result === false) {
            throw new RuntimeException('the query did not run');
        }
        $this->assertSame('1', (string) $result->fetchColumn(), 'SELECT 1');
    }
}
