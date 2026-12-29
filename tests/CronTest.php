<?php

declare(strict_types=1);

use GamesList\Data\GameStore;

final class CronTest extends TestCase
{
    private const string KEY = 'k3y-0123456789abcdef0123456789abcdef';

    private TestSite $site;

    /** @param array<string, mixed> $settings */
    private function setUpSite(array $settings = ['cron' => ['key' => self::KEY]], int $rateMax = 20): void
    {
        $this->site = new TestSite($this->listDatabase(), $settings, rateMax: $rateMax);
    }

    private function trigger(?string $key = self::KEY, string $method = 'POST', string $ip = '203.0.113.9'): \GamesList\Http\Response
    {
        $headers = $key === null ? [] : ['x-cron-key' => $key];
        return $method === 'POST' ? $this->site->post('/cron/check', [], [], $headers, $ip) : $this->site->request($method, '/cron/check');
    }

    public function testItIsOffUntilAKeyIsSet(): void
    {
        foreach ([['cron' => ['key' => '']], ['cron' => ['key' => str_repeat('k', 31)]]] as $settings) {
            $this->setUpSite($settings);
            $this->site->addGame();
            foreach (['POST', 'GET', 'PUT'] as $method) {
                $response = $this->trigger($method === 'POST' ? str_repeat('k', 31) : null, $method);
                $this->assertSame(404, $response->status, "{$method} with no usable key is a 404, even with the key in the header");
            }
            $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
        }
        $this->setUpSite(['cron' => ['key' => str_repeat('k', 32)]]);
        $this->assertSame(200, $this->trigger(str_repeat('k', 32))->status, 'a key of 32 characters switches it on');
    }

    public function testOnlyAPostIsAccepted(): void
    {
        $this->setUpSite();
        foreach (['GET', 'HEAD', 'PUT', 'DELETE', 'PATCH'] as $method) {
            $response = $this->trigger(self::KEY, $method);
            $this->assertSame(405, $response->status, $method);
            $this->assertSame('POST', $response->header('Allow'), "{$method}: says what is allowed");
        }
        $this->assertSame(404, $this->site->post('/cron', [], [], ['x-cron-key' => self::KEY])->status, 'only /cron/check');
        $this->assertSame(404, $this->site->post('/cron/check/x', [], [], ['x-cron-key' => self::KEY])->status, 'no extra path');
    }

    public function testAWrongOrMissingKeyIsForbidden(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        foreach ([null, '', 'wrong', substr(self::KEY, 1), self::KEY . 'x', strtoupper(self::KEY)] as $key) {
            $response = $this->trigger($key);
            $this->assertSame(403, $response->status, 'key ' . var_export($key, true));
            $this->assertSame("Forbidden\n", $response->body, 'a bare answer');
        }
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
        $viaUrl = $this->site->app->handle(new \GamesList\Http\Request('POST', '/cron/check', ['key' => self::KEY], ['key' => self::KEY]));
        $this->assertSame(403, $viaUrl->status, 'the key is only taken from the header, not the URL or the body');
    }

    public function testWrongKeysCountAgainstTheClientsLimit(): void
    {
        $this->setUpSite(rateMax: 3);
        foreach ([1, 2, 3] as $n) {
            $this->assertSame(403, $this->trigger('wrong')->status, "guess {$n}");
        }
        $this->assertSame(429, $this->trigger('wrong')->status, 'the fourth guess is refused for now');
        $this->assertSame(200, $this->trigger(self::KEY, 'POST', '198.51.100.7')->status, 'another client with the right key is let in');
        $this->site->now += 600;
        $this->assertSame(403, $this->trigger('wrong')->status, 'the count starts again in the next window');
    }

    public function testTheRightKeyRunsTheCheckAndAnswersOneLineOfPlainText(): void
    {
        $this->setUpSite();
        $this->site->addGame(['name' => 'Old'], 'https://a.example.org');
        $this->site->addGame([], 'https://b.example.org');
        $this->site->addGame([], 'https://c.example.org');
        $this->site->addGame([], 'https://d.example.org');
        $this->site->serve(Fixtures::listing(['name' => 'New'], 'https://a.example.org'));
        $this->site->transport->answer(Fixtures::fileUrl('https://b.example.org'), Fixtures::status(404));
        $this->site->transport->answer(Fixtures::fileUrl('https://c.example.org'), Fixtures::status(500));
        $this->site->now += 60;
        $response = $this->trigger();
        $this->assertSame(200, $response->status, 'status');
        $this->assertSame("checked 4, updated 2, marked not answering 1, removed 1, left for next run 0\n", $response->body, 'the summary');
        $this->assertSame('text/plain; charset=utf-8', $response->header('Content-Type'), 'plain text');
        $this->assertSame('no-store', $response->header('Cache-Control'), 'not cached');
        $this->assertSame([], $response->cookies, 'no cookie');
        $this->assertSame(null, $response->header('Set-Cookie'), 'no Set-Cookie');
        $this->assertSame('New', $this->site->store->find('https://a.example.org')?->listing['name'], 'the game was updated');
        $this->assertSame(null, $this->site->store->find('https://b.example.org'), 'the opted-out game was removed');
    }

    public function testTheBudgetComesFromTheSettingsAndLeavesTheRest(): void
    {
        $this->setUpSite(['cron' => ['key' => self::KEY, 'budget' => 25]]);
        foreach (['a', 'b', 'c', 'd'] as $i => $name) {
            $this->site->now = 1_800_000_000 + $i;
            $this->site->addGame([], "https://{$name}.example.org");
            $this->site->transport->answer(Fixtures::fileUrl("https://{$name}.example.org"), function () use ($name): \GamesList\Net\HttpResponse {
                $this->site->now += 10;
                return Fixtures::ok(Fixtures::listing([], "https://{$name}.example.org"));
            });
        }
        $this->site->now = 1_800_001_000;
        $this->assertSame("checked 3, updated 3, marked not answering 0, removed 0, left for next run 1\n", $this->trigger()->body, 'three reads fit in 25 seconds');
        $this->assertSame("checked 3, updated 3, marked not answering 0, removed 0, left for next run 1\n", $this->trigger()->body, 'the next run reads d first, then two more');
        $first = array_map(static fn($g) => $g->url, $this->site->store->oldestFirst());
        $this->assertSame('https://c.example.org', $first[0] ?? '', 'the game left over by the first run goes first in the third');
    }

    public function testOnlyOneRunAtATime(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $other = new GameStore($this->connection(), $this->tables());
        $this->assertTrue($other->lockChecks(), 'another run holds the lock');
        $response = $this->trigger();
        $this->assertSame(409, $response->status, 'status');
        $this->assertSame("A check is already running\n", $response->body, 'body');
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
        $other->unlockChecks();
        $this->assertSame(200, $this->trigger()->status, 'it runs once the other is done');
    }

    public function testTheCheckDeletesOldRateLimitCounts(): void
    {
        $pdo = $this->listDatabase();
        $this->site = new TestSite($pdo, ['cron' => ['key' => self::KEY]]);
        $this->assertSame(403, $this->trigger('wrong', 'POST', '203.0.113.50')->status, 'a wrong key counts against its client');
        $this->assertSame(1, $this->rateLimitRows($pdo), 'one count is stored');
        $this->site->now += 3600;
        $this->assertSame(200, $this->trigger()->status, 'the check runs an hour later');
        $this->assertSame(0, $this->rateLimitRows($pdo), 'and deletes the count from an hour ago');
    }

    private function rateLimitRows(PDO $pdo): int
    {
        $count = $pdo->query('SELECT COUNT(*) FROM ' . $this->tables()->rateLimits());
        return $count === false ? -1 : (int) $count->fetchColumn();
    }

    public function testTheTriggerCarriesTheSecurityHeaders(): void
    {
        $this->setUpSite();
        foreach ([$this->trigger(), $this->trigger('wrong'), $this->trigger(self::KEY, 'GET')] as $response) {
            $this->assertSame('nosniff', $response->header('X-Content-Type-Options'), 'nosniff');
            $this->assertContains("default-src 'none'", (string) $response->header('Content-Security-Policy'), 'CSP');
        }
    }
}
