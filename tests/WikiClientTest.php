<?php

declare(strict_types=1);

use GamesList\Wiki\BotConfig;
use GamesList\Wiki\BotProblem;
use GamesList\Wiki\WikiClient;

/** The client's flow against answers made up in the test; nothing here touches a network. */
final class WikiClientTest extends TestCase
{
    private const string PASSWORD = 'hunter2-bot-password';

    /** @var list<array{string, array<mixed>}> */
    private array $sent = [];

    /** @var list<int> */
    private array $slept = [];

    private string $dir = '';

    /**
     * @param list<array<string, mixed>|string> $answers one for each request, in order
     */
    private function client(array $answers): WikiClient
    {
        $this->dir = sys_get_temp_dir() . '/wiki-client-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700);
        file_put_contents($this->dir . '/b.ini', "user = Test bot@sessions\npassword = " . self::PASSWORD . "\n");
        chmod($this->dir . '/b.ini', 0600);
        $config = BotConfig::load($this->dir, 'b');
        unlink($this->dir . '/b.ini');
        rmdir($this->dir);
        $this->sent = $this->slept = [];
        $http = function (string $method, array $fields) use (&$answers): string {
            $this->sent[] = [$method, $fields];
            $next = array_shift($answers);
            if ($next === null) {
                throw new RuntimeException('more requests than answers');
            }
            return is_string($next) ? $next : (string) json_encode($next);
        };
        return new WikiClient($config, $http, function (int $seconds): void {
            $this->slept[] = $seconds;
        });
    }

    /** @return array<string, mixed> */
    private static function loginToken(): array
    {
        return ['query' => ['tokens' => ['logintoken' => 'LT+\\']]];
    }

    /** @return array<string, mixed> */
    private static function loginOk(): array
    {
        return ['login' => ['result' => 'Success', 'lgusername' => 'Test bot']];
    }

    /** @return array<string, mixed> */
    private static function csrf(): array
    {
        return ['query' => ['tokens' => ['csrftoken' => 'CT+\\']]];
    }

    public function testLoggingInSendsATokenThenTheBotPassword(): void
    {
        $client = $this->client([self::loginToken(), self::loginOk()]);
        $client->login();
        $this->assertSame('GET', $this->sent[0][0], 'the token is read with GET');
        $this->assertSame('login', $this->sent[0][1]['type'] ?? null, 'a login token');
        $this->assertSame('POST', $this->sent[1][0], 'the login is a POST');
        $this->assertSame('LT+\\', $this->sent[1][1]['lgtoken'] ?? null, 'the token comes back');
        $this->assertSame('Test bot@sessions', $this->sent[1][1]['lgname'] ?? null, 'the login name');
        $this->assertSame(self::PASSWORD, $this->sent[1][1]['lgpassword'] ?? null, 'the password');
        foreach ($this->sent as [, $fields]) {
            $this->assertSame('json', $fields['format'] ?? null, 'json');
            $this->assertSame('2', $fields['formatversion'] ?? null, 'format version 2');
            $this->assertSame('5', $fields['maxlag'] ?? null, 'maxlag');
        }
    }

    public function testAFailedLoginNamesTheReasonButNotThePassword(): void
    {
        $client = $this->client([self::loginToken(), ['login' => ['result' => 'Failed', 'reason' => 'Bad password ' . self::PASSWORD . ' given']]]);
        try {
            $client->login();
        } catch (BotProblem $e) {
            $this->assertContains('Signing in as Test bot@sessions failed', $e->getMessage(), 'says what failed');
            $this->assertTrue(!str_contains($e->getMessage(), self::PASSWORD), 'no password: ' . $e->getMessage());
            return;
        }
        throw new RuntimeException('expected a BotProblem');
    }

    public function testAnApiErrorShowsItsCodeAndInfoWithoutAnEchoedPassword(): void
    {
        $client = $this->client([['error' => ['code' => 'badcreds', 'info' => 'Cannot use ' . self::PASSWORD . ' here']]]);
        try {
            $client->userInfo();
        } catch (BotProblem $e) {
            $this->assertContains('badcreds', $e->getMessage(), 'the code');
            $this->assertContains('Cannot use', $e->getMessage(), 'the info');
            $this->assertTrue(!str_contains($e->getMessage(), self::PASSWORD), 'no password: ' . $e->getMessage());
            return;
        }
        throw new RuntimeException('expected a BotProblem');
    }

    public function testALaggingWikiIsRetriedAFewTimesThenGivenUpOn(): void
    {
        $lag = ['error' => ['code' => 'maxlag', 'info' => 'Waiting for a database server']];
        $client = $this->client([$lag, $lag, ['query' => ['userinfo' => ['name' => 'Test bot']]]]);
        $info = $client->userInfo();
        $this->assertSame('Test bot', $info['name'] ?? null, 'the third try works');
        $this->assertSame([2, 4], $this->slept, 'it waited between tries');

        $client = $this->client([$lag, $lag, $lag, $lag, $lag, $lag]);
        $this->assertThrows(fn() => $client->userInfo(), BotProblem::class, 'maxlag', 'gives up after five tries');
        $this->assertSame(5, count($this->sent), 'five requests in all');
    }

    public function testAnAnswerThatIsNotJsonIsRefused(): void
    {
        $client = $this->client(['<html>nope</html>']);
        $this->assertThrows(fn() => $client->userInfo(), BotProblem::class, 'did not answer with JSON', 'html');
    }

    public function testReadingAPage(): void
    {
        $client = $this->client([
            ['query' => ['pages' => [['title' => 'A', 'revisions' => [['slots' => ['main' => ['content' => "text\n"]]]]]]]],
            ['query' => ['pages' => [['title' => 'B', 'missing' => true]]]],
        ]);
        $this->assertSame("text\n", $client->read('A'), 'the wikitext');
        $this->assertSame(null, $client->read('B'), 'null when missing');
    }

    public function testSavingReportsNewChangedAndUnchanged(): void
    {
        $cases = [
            [['result' => 'Success', 'title' => 'Page', 'new' => true], 'saved Page (new)'],
            [['result' => 'Success', 'title' => 'Page', 'oldrevid' => 3, 'newrevid' => 4], 'saved Page (changed)'],
            [['result' => 'Success', 'title' => 'Page', 'nochange' => true], 'saved Page (no change)'],
        ];
        foreach ($cases as [$edit, $line]) {
            $client = $this->client([self::csrf(), ['edit' => $edit]]);
            $this->assertSame($line, $client->write('Page', 'body', 'why'), $line);
            $this->assertSame('CT+\\', $this->sent[1][1]['token'] ?? null, 'the edit carries the csrf token');
            $this->assertTrue(!isset($this->sent[1][1]['bot']) && !isset($this->sent[1][1]['createonly']) && !isset($this->sent[1][1]['nocreate']), 'no bot, createonly or nocreate');
        }
    }

    public function testTheCsrfTokenIsFetchedOnce(): void
    {
        $client = $this->client([self::csrf(), ['edit' => ['result' => 'Success', 'title' => 'A']], ['edit' => ['result' => 'Success', 'title' => 'B']]]);
        $client->write('A', 'x', '');
        $client->write('B', 'y', '');
        $this->assertSame(3, count($this->sent), 'one token request and two edits');
    }

    public function testAnEditThatIsNotAcceptedIsAProblem(): void
    {
        $client = $this->client([self::csrf(), ['edit' => ['result' => 'Failure', 'info' => 'Nope']]]);
        $this->assertThrows(fn() => $client->write('A', 'x', ''), BotProblem::class, 'did not save', 'a failure');
    }

    public function testAFileHashIsReadFromTheImageInfo(): void
    {
        $client = $this->client([
            ['query' => ['pages' => [['title' => 'File:A.webp', 'imageinfo' => [['sha1' => 'abc123']]]]]],
            ['query' => ['pages' => [['title' => 'File:B.webp', 'missing' => true, 'known' => false]]]],
        ]);
        $this->assertSame('abc123', $client->fileHash('A.webp'), 'the stored hash');
        $this->assertSame(null, $client->fileHash('B.webp'), 'none for a new file');
    }

    public function testAnUploadWithWarningsIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'wb');
        $this->assertTrue($path !== false, 'a temporary file');
        try {
            $client = $this->client([self::csrf(), ['upload' => ['result' => 'Warning', 'warnings' => ['duplicate' => ['File:Other.webp']]]]]);
            $this->assertThrows(fn() => $client->upload((string) $path, 'A.webp', '', '', false), BotProblem::class, 'duplicate', 'warnings stop a new upload');
            $client = $this->client([self::csrf(), ['upload' => ['result' => 'Success']]]);
            $this->assertSame('uploaded File:A.webp (replaced)', $client->upload((string) $path, 'A.webp', 'text', 'why', true), 'replace');
            $this->assertSame('1', $this->sent[1][1]['ignorewarnings'] ?? null, 'a replacement ignores the same-name warning');
        } finally {
            unlink((string) $path);
        }
    }

    public function testDeleting(): void
    {
        $client = $this->client([self::csrf(), ['delete' => ['title' => 'A', 'reason' => 'x', 'logid' => 9]]]);
        $this->assertSame('deleted A', $client->delete('A', 'x'), 'confirmed');
        $client = $this->client([self::csrf(), ['error' => ['code' => 'permissiondenied', 'info' => 'You may not delete']]]);
        $this->assertThrows(fn() => $client->delete('A', 'x'), BotProblem::class, 'permissiondenied', 'the API error is shown');
    }
}
