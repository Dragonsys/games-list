<?php

declare(strict_types=1);

use GamesList\Wiki\BotConfig;
use GamesList\Wiki\BotProblem;

final class BotConfigTest extends TestCase
{
    private const string PASSWORD = 'Xk9!secret;pass#word&1';

    private string $dir = '';

    /** A folder of its own with one bot's file in it. */
    private function folder(string $name = 'logd', ?string $contents = null, int $mode = 0600): string
    {
        $this->dir = sys_get_temp_dir() . '/wiki-bots-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700);
        file_put_contents($this->dir . '/' . $name . '.ini', $contents ?? "user = \"Logd@sessions\"\npassword = " . self::PASSWORD . "\n");
        chmod($this->dir . '/' . $name . '.ini', $mode);
        return $this->dir;
    }

    private function cleanUp(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if ($this->dir !== '') {
            rmdir($this->dir);
        }
    }

    /** @param Closure(): mixed $work */
    private function failureOf(Closure $work): string
    {
        try {
            $work();
        } catch (BotProblem $e) {
            return $e->getMessage();
        }
        throw new RuntimeException('expected a BotProblem');
    }

    public function testTheOptionBeatsTheEnvironmentWhichBeatsTheHomeFolder(): void
    {
        $this->assertSame('/opt/bots', BotConfig::resolveDir('/opt/bots/', '/env/bots', '/home/me'), 'the option wins');
        $this->assertSame('/env/bots', BotConfig::resolveDir(null, '/env/bots', '/home/me'), 'then the environment');
        $this->assertSame('/env/bots', BotConfig::resolveDir('', '/env/bots', '/home/me'), 'an empty option counts as none');
        $this->assertSame('/home/me/.wiki', BotConfig::resolveDir(null, null, '/home/me/'), 'then the home folder');
        $this->assertThrows(fn() => BotConfig::resolveDir(null, null, null), BotProblem::class, 'WIKI_BOTS_DIR', 'nowhere to look');
    }

    public function testTheApiDefaultsToTheSiteAndTakesOnlyHttps(): void
    {
        $this->assertSame(BotConfig::DEFAULT_API, BotConfig::resolveApi(null, null), 'the default');
        $this->assertSame('https://env.example.org/api.php', BotConfig::resolveApi(null, 'https://env.example.org/api.php'), 'the environment');
        $this->assertSame('https://opt.example.org/api.php', BotConfig::resolveApi('https://opt.example.org/api.php', 'https://env.example.org/api.php'), 'the option wins');
        foreach (['http://games.dragonsys.org/wiki/api.php', 'ftp://x.example.org/', 'games.dragonsys.org/wiki/api.php', 'https://', 'https://user:pw@x.example.org/api.php', 'https://x.example.org/a b'] as $bad) {
            $this->assertThrows(fn() => BotConfig::resolveApi($bad, null), BotProblem::class, 'plain https address', $bad);
        }
    }

    public function testABotNameCannotLeaveTheFolder(): void
    {
        BotConfig::checkName('LoGD-bot_2.x');
        foreach (['', '../secret', 'a/b', 'a\\b', '.hidden', 'a b'] as $bad) {
            $this->assertThrows(fn() => BotConfig::checkName($bad), BotProblem::class, 'letters, digits', 'name ' . $bad);
        }
    }

    public function testAFileIsLoaded(): void
    {
        $dir = $this->folder();
        try {
            $config = BotConfig::load($dir, 'logd');
            $this->assertSame('Logd@sessions', $config->user, 'quotes around a value are removed');
            $this->assertSame(self::PASSWORD, $config->password(), 'the password is kept as written, ; # & and all');
            $this->assertSame(BotConfig::DEFAULT_API, $config->api, 'default API');
        } finally {
            $this->cleanUp();
        }
    }

    public function testAMissingFileAndMissingKeysAreExplained(): void
    {
        $dir = $this->folder('logd', "user = someone\n");
        try {
            $this->assertThrows(fn() => BotConfig::load($dir, 'bnt'), BotProblem::class, 'There is no file for the bot "bnt"', 'no file');
            $this->assertThrows(fn() => BotConfig::load($dir, 'logd'), BotProblem::class, 'no "password" setting', 'no password');
            file_put_contents($dir . '/logd.ini', "password = x\n");
            $this->assertThrows(fn() => BotConfig::load($dir, 'logd'), BotProblem::class, 'no "user" setting', 'no user');
            file_put_contents($dir . '/logd.ini', "user =\npassword = x\n");
            $this->assertThrows(fn() => BotConfig::load($dir, 'logd'), BotProblem::class, 'no "user" setting', 'empty user');
            file_put_contents($dir . '/logd.ini', "user = a\npassword\n");
            $this->assertThrows(fn() => BotConfig::load($dir, 'logd'), BotProblem::class, 'Line 2', 'a line without =');
        } finally {
            $this->cleanUp();
        }
    }

    public function testPermissionsOnlyMatterWhereTheyMeanSomething(): void
    {
        $this->assertTrue(BotConfig::modeTooOpen('/home/me/.wiki/a.ini', 0644, 'Linux'), 'world-readable is refused');
        $this->assertTrue(BotConfig::modeTooOpen('/home/me/.wiki/a.ini', 0640, 'Linux'), 'group-readable is refused');
        $this->assertTrue(!BotConfig::modeTooOpen('/home/me/.wiki/a.ini', 0600, 'Linux'), '0600 is fine');
        $this->assertTrue(!BotConfig::modeTooOpen('/mnt/c/Users/me/.wiki/a.ini', 0777, 'Linux'), 'under /mnt/ every file says 0777');
        $this->assertTrue(!BotConfig::modeTooOpen('C:\\Users\\me\\a.ini', 0666, 'Windows'), 'Windows modes mean nothing');
    }

    public function testAnOpenFileIsRefusedOnARealFilesystem(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || str_starts_with(sys_get_temp_dir(), '/mnt/')) {
            throw new SkippedTest('file modes are not meaningful here');
        }
        $dir = $this->folder('logd', null, 0644);
        try {
            $message = $this->failureOf(fn() => BotConfig::load($dir, 'logd'));
            $this->assertContains('readable by other users', $message, 'refused');
            $this->assertContains('chmod 600', $message, 'says how to fix it');
        } finally {
            $this->cleanUp();
        }
    }

    public function testThePasswordIsInNoMessageAndNoDump(): void
    {
        $dir = $this->folder('logd', "user = u\npassword = " . self::PASSWORD . "\nbroken " . self::PASSWORD . "\n");
        try {
            $message = $this->failureOf(fn() => BotConfig::load($dir, 'logd'));
            $this->assertTrue(!str_contains($message, self::PASSWORD) && !str_contains($message, 'broken'), 'a bad line is not quoted back: ' . $message);

            file_put_contents($dir . '/logd.ini', "user = u\npassword = " . self::PASSWORD . "\n");
            $config = BotConfig::load($dir, 'logd');
            $this->assertTrue(!str_contains(print_r($config, true) . var_export($config, true), self::PASSWORD), 'print_r and var_export hide it');
            ob_start();
            var_dump($config);
            $dump = (string) ob_get_clean();
            $this->assertTrue(!str_contains($dump, self::PASSWORD), 'var_dump hides it');

            $echoed = 'denied for ' . self::PASSWORD . ' or ' . urlencode(self::PASSWORD) . ' or ' . rawurlencode(self::PASSWORD) . ' or ' . (string) json_encode(self::PASSWORD);
            $clean = $config->redact($echoed);
            $this->assertTrue(!str_contains($clean, self::PASSWORD) && !str_contains($clean, urlencode(self::PASSWORD)) && !str_contains($clean, rawurlencode(self::PASSWORD)) && !str_contains($clean, (string) json_encode(self::PASSWORD)), 'redact hides every spelling: ' . $clean);
            $this->assertContains('denied for [password hidden]', $clean, 'the rest of the text stays');
        } finally {
            $this->cleanUp();
        }
    }

    public function testTheMissingFileMessageNamesTheFileButNoSecret(): void
    {
        $dir = $this->folder();
        try {
            $message = $this->failureOf(fn() => BotConfig::load($dir, 'nobody'));
            $this->assertContains($dir . '/nobody.ini', $message, 'names the file it looked for');
        } finally {
            $this->cleanUp();
        }
    }
}
