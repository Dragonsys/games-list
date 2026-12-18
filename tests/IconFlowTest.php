<?php

declare(strict_types=1);

use GamesList\Http\Response;
use GamesList\Icon\IconStore;
use GamesList\Net\HttpResponse;
use GamesList\Web\Csrf;

/** The icon through the whole list: joining, the check job, removal, the page, the feed and the route that serves it. */
final class IconFlowTest extends TestCase
{
    private const string GAME = 'https://game.example.org';
    private const string ICON = 'https://game.example.org/favicon.ico';
    private const int DAY = 86400;

    private TestSite $site;

    /**
     * @param array<string, mixed> $settings
     */
    private function setUpSite(array $settings = []): void
    {
        $this->site = new TestSite($this->listDatabase(), $settings);
    }

    private function serveIcon(string $bytes, ?string $etag = '"v1"', ?string $modified = 'Mon, 01 Jan 2026 00:00:00 GMT', string $url = self::ICON): void
    {
        $this->site->transport->answer($url, new HttpResponse(200, 'image/png', $bytes, null, $etag, $modified));
    }

    /** @param array<string, mixed> $changes */
    private function join(array $changes = []): Response
    {
        $this->site->serve(Fixtures::listing($changes));
        $page = $this->site->get('/join', ['url' => self::GAME]);
        preg_match('/name="csrf" value="([a-f0-9]{32})"/', $page->body, $m);
        $token = $m[1] ?? throw new RuntimeException('no token');
        return $this->site->post('/join', ['url' => self::GAME, 'csrf' => $token], [Csrf::COOKIE => $token]);
    }

    private function name(): string
    {
        return IconStore::name(self::GAME);
    }

    private function file(): string
    {
        return $this->site->iconDir . '/' . $this->name() . '.png';
    }

    private function iconCalls(): int
    {
        return count($this->site->transport->callsTo('/favicon.ico'));
    }

    private function hash(): string
    {
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon !== null && $game->icon->hash !== null, 'the game has a stored icon');
        return $game->icon->hash;
    }

    public function testJoiningFetchesTheIconOnceAndTheListShowsIt(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16, [5, 6, 7]));
        $this->assertSame(200, $this->join()->status, 'joined');
        $this->assertSame(1, $this->iconCalls(), 'the icon was fetched');
        $this->assertTrue(is_file($this->file()), 'and stored under a hash of the address');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon !== null, 'the row knows the icon');
        $this->assertSame(self::ICON, $game->icon->src, 'its source');
        $this->assertSame('"v1"', $game->icon->etag, 'its ETag');
        $this->assertSame('Mon, 01 Jan 2026 00:00:00 GMT', $game->icon->modified, 'its Last-Modified');
        $this->assertSame($this->site->now, $game->icon->checkedAt, 'when it was fetched');
        $this->assertSame(hash_file('sha256', $this->file()), $game->icon->hash, 'the hash of the stored file');

        $body = $this->site->get('/')->body;
        $v = substr($this->hash(), 0, 8);
        $this->assertContains('<img class="game-icon" src="/icon/' . $this->name() . '.png?v=' . $v . '" width="24" height="24" alt=""> <a class="game-link"', $body, 'the icon comes before the name');
        $this->assertNotContains('game.example.org/favicon.ico', $body, 'the page never names the game\'s own address for the icon');

        $this->join();
        $this->assertSame(1, $this->iconCalls(), 'joining again does not fetch it again');
    }

    public function testTheFeedKeepsTheGamesAddressAndAddsTheLocalCopy(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $feed = json_decode($this->site->get('/games.json')->body, true, 16, JSON_THROW_ON_ERROR);
        $games = is_array($feed) ? ($feed['games'] ?? null) : null;
        $entry = is_array($games) ? ($games[0] ?? null) : null;
        $this->assertTrue(is_array($entry), 'a game in the feed');
        $this->assertSame(self::ICON, $entry['icon'], 'the original address');
        $this->assertSame('/icon/' . $this->name() . '.png?v=' . substr($this->hash(), 0, 8), $entry['icon_local'], 'the list\'s own path');
    }

    public function testAFailedIconNeverStopsAJoinAndShowsNoImage(): void
    {
        $this->setUpSite();
        $this->site->transport->answer(self::ICON, new HttpResponse(404, 'text/html', 'no'));
        $response = $this->join();
        $this->assertSame(200, $response->status, 'joined anyway');
        $this->assertContains('is on the list', $response->body, 'said so');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon !== null && $game->icon->hash === null, 'no icon stored');
        $this->assertContains('status 404', (string) $game->icon->error, 'the reason is kept in the row');
        $this->assertSame(false, is_file($this->file()), 'no file');
        $this->assertNotContains('game-icon', $this->site->get('/')->body, 'no image');
        $feed = $this->site->get('/games.json')->body;
        $this->assertNotContains('icon_local', $feed, 'no local copy in the feed');
        $this->assertContains('"icon":"' . self::ICON . '"', str_replace('\\/', '/', $feed), 'the game\'s own address stays');
    }

    public function testAnImageThatIsRefusedIsAFailedIconToo(): void
    {
        $this->setUpSite();
        $this->serveIcon('<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->assertSame(200, $this->join()->status, 'joined');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon !== null && !$game->icon->stored() && $game->icon->error !== null, 'refused with a reason');
    }

    public function testAGameWithNoIconAddressHasNoIcon(): void
    {
        $this->setUpSite();
        $this->join(['icon' => null]);
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon === null, 'no icon state');
        $this->assertSame(0, $this->iconCalls(), 'nothing fetched');
        $this->assertNotContains('game-icon', $this->site->get('/')->body, 'no image');
    }

    public function testTheCheckFetchesAgainOnlyWhenTheAddressChanges(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16, [255, 0, 0]));
        $this->join();
        $first = $this->hash();

        $this->site->now += 3600;
        $this->site->checker->run();
        $this->assertSame(1, $this->iconCalls(), 'an hour later the check does not fetch it again');
        $this->assertSame($first, $this->hash(), 'same icon');

        $new = self::GAME . '/img/new.png';
        $this->site->serve(Fixtures::listing(['icon' => $new]));
        $this->serveIcon(Images::png(16, 16, [0, 0, 255]), '"n"', null, $new);
        $this->site->now += 3600;
        $this->site->checker->run();
        $this->assertSame(1, count($this->site->transport->callsTo('/img/new.png')), 'the new address was fetched');
        $this->assertTrue($this->hash() !== $first, 'a new icon');
        $this->assertSame([0, 0, 255, 255], Images::pixel((string) file_get_contents($this->file()), 32, 32), 'the file was replaced in place');
        $game = $this->site->store->find(self::GAME);
        $this->assertSame($new, $game?->icon?->src, 'the row names the new source');
        $this->assertSame([$this->name() . '.png'], array_values(array_diff(scandir($this->site->iconDir) ?: [], ['.', '..'])), 'one file only');
    }

    public function testTheCheckRepairsAMissingFile(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        unlink($this->file());
        $this->site->now += 3600;
        $this->site->checker->run();
        $this->assertTrue(is_file($this->file()), 'back');
        $this->assertSame(2, $this->iconCalls(), 'by fetching it again');
    }

    public function testAboutOnceAWeekTheCheckAsksWhetherTheSameAddressHoldsANewPicture(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16, [1, 1, 1]));
        $this->join();
        $first = $this->hash();

        $this->site->now += 7 * self::DAY;
        $this->site->transport->answer(self::ICON, new HttpResponse(304, '', ''));
        $this->site->checker->run();
        $calls = $this->site->transport->callsTo('/favicon.ico');
        $this->assertSame(2, count($calls), 'asked again after a week');
        $this->assertContains('If-None-Match: "v1"', implode("\n", $calls[1]['headers']), 'with the ETag');
        $this->assertContains('If-Modified-Since: Mon, 01 Jan 2026 00:00:00 GMT', implode("\n", $calls[1]['headers']), 'and Last-Modified');
        $this->assertSame($first, $this->hash(), '304 keeps the icon');
        $game = $this->site->store->find(self::GAME);
        $this->assertSame($this->site->now, $game?->icon?->checkedAt, 'and counts as checked');

        $this->site->now += 6 * self::DAY;
        $this->site->checker->run();
        $this->assertSame(2, $this->iconCalls(), 'not asked again before another week');

        $this->site->now += 2 * self::DAY;
        $this->serveIcon(Images::png(16, 16, [2, 2, 2]), '"v2"', 'Tue, 02 Feb 2027 00:00:00 GMT');
        $this->site->checker->run();
        $this->assertTrue($this->hash() !== $first, '200 replaces it');
        $this->assertSame([2, 2, 2, 255], Images::pixel((string) file_get_contents($this->file()), 32, 32), 'the file holds the new picture');
    }

    public function testTheRecheckPeriodComesFromTheSettings(): void
    {
        $this->setUpSite(['icon_recheck_days' => 2]);
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $this->site->now += 2 * self::DAY;
        $this->site->transport->answer(self::ICON, new HttpResponse(304, '', ''));
        $this->site->checker->run();
        $this->assertSame(2, $this->iconCalls(), 'asked after 2 days');
    }

    public function testABrokenIconNeverFailsTheCheck(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $this->site->now += 8 * self::DAY;
        $this->site->serve(Fixtures::listing(['name' => 'Renamed']));
        $this->site->transport->answer(self::ICON, new HttpResponse(0, '', '', HttpResponse::TIMEOUT));
        $summary = $this->site->checker->run();
        $this->assertTrue($summary !== null && $summary->updated === 1 && $summary->notAnswering === 0, 'the game was updated and still answers');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null, 'still listed');
        $this->assertSame('Renamed', $game->listing['name'], 'its listing is fresh');
        $this->assertContains('did not arrive', (string) $game->icon?->error, 'the icon failure is in the row');
        $this->assertTrue(is_file($this->file()), 'and the old picture is kept');
    }

    public function testTheIconFileGoesWhenTheGameDoes(): void
    {
        // The game opts out (404).
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $this->assertTrue(is_file($this->file()), 'there');
        $this->site->transport->answer(Fixtures::fileUrl(self::GAME), Fixtures::status(404));
        $this->site->checker->run();
        $this->assertSame(false, is_file($this->file()), 'gone with a 404');

        // Three days of failures.
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $this->site->transport->answer(Fixtures::fileUrl(self::GAME), Fixtures::status(500));
        $this->site->now += 3600;
        $this->site->checker->run();
        $this->assertTrue(is_file($this->file()), 'kept while it only fails for a while');
        $this->site->now += 3 * self::DAY;
        $this->site->checker->run();
        $this->assertSame(null, $this->site->store->find(self::GAME), 'removed after the failure period');
        $this->assertSame(false, is_file($this->file()), 'its icon with it');

        // The admin removes it.
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $this->site->transport->answer(Fixtures::fileUrl(self::GAME), Fixtures::status(404));
        $this->assertSame(200, $this->site->get('/leave', ['url' => self::GAME])->status, 'leave answers');
        $this->assertSame(null, $this->site->store->find(self::GAME), 'removed');
        $this->assertSame(false, is_file($this->file()), 'and its icon');
    }

    public function testTheIconIsServedWithLongLivedCacheHeaders(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $path = '/icon/' . $this->name() . '.png';
        $response = $this->site->get($path, ['v' => substr($this->hash(), 0, 8)]);
        $this->assertSame(200, $response->status, 'status');
        $this->assertSame('image/png', $response->header('Content-Type'), 'a PNG');
        $this->assertSame('public, max-age=31536000, immutable', $response->header('Cache-Control'), 'cached for a year');
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'), 'nosniff');
        $this->assertSame(file_get_contents($this->file()), $response->body, 'the stored file');
        $this->assertContains("img-src 'self'", (string) $response->header('Content-Security-Policy'), 'the policy still allows only the list\'s own pictures');
        $this->assertSame(200, $this->site->get($path)->status, 'the version is not needed');
        $this->assertSame(200, $this->site->request('HEAD', $path)->status, 'HEAD works');
        $this->assertSame(405, $this->site->request('POST', $path)->status, 'POST does not');
    }

    public function testOnlyAStrictNameIsServed(): void
    {
        $this->setUpSite();
        $this->serveIcon(Images::png(16, 16));
        $this->join();
        $name = $this->name();
        $other = str_repeat('a', 32);
        file_put_contents($this->site->iconDir . '/secret.txt', 'secret');
        foreach ([
            '/icon/' . $other . '.png' => 'a well-formed name with no file',
            '/icon/' . strtoupper($name) . '.png' => 'upper case',
            '/icon/' . substr($name, 1) . '.png' => 'too short',
            '/icon/' . $name . '.PNG' => 'another extension case',
            '/icon/' . $name . '.png.php' => 'a double extension',
            '/icon/' . $name => 'no extension',
            '/icon/secret.txt' => 'a file that is not an icon',
            '/icon/../secret.txt' => 'a path trick',
            '/icon/%2e%2e/' . $name . '.png' => 'an encoded path trick',
            '/icon/' . $name . '.png/more' => 'extra segments',
            '/icon/' => 'the folder',
            '/icon' => 'no name',
        ] as $path => $what) {
            $response = $this->site->get($path);
            $this->assertSame(404, $response->status, $what);
            $this->assertNotContains('secret', $response->body, $what . ': nothing leaks');
        }
    }

    public function testIconIsReservedAsAnEngineKey(): void
    {
        $this->assertThrows(
            static fn() => (new \GamesList\Listing\ListingValidator())->validate(Fixtures::listing(['engine' => ['key' => 'icon', 'name' => 'X', 'version' => '1.0.0']]), self::GAME),
            \GamesList\Listing\ListingProblem::class,
            'reserved',
            'the key of the icon route',
        );
    }
}
