<?php

declare(strict_types=1);

use GamesList\Http\Response;
use GamesList\Icon\IconStore;
use GamesList\Net\HttpResponse;

/** A game's own calls: `POST /register` and `POST /unregister`, on the fake transport. */
final class RegisterTest extends TestCase
{
    private const string GAME = 'https://game.example.org';

    private TestSite $site;

    private function setUpSite(int $rateMax = 20, int $maxGames = 100): void
    {
        $this->site = new TestSite($this->listDatabase(), ['max_games' => $maxGames], rateMax: $rateMax);
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $data = json_decode($response->body, true, 8, JSON_THROW_ON_ERROR);
        $this->assertTrue(is_array($data), 'the body is a JSON object');
        /** @var array<string, mixed> $data */
        return $data;
    }

    private function error(Response $response): string
    {
        return $this->errorOf($this->data($response));
    }

    /** @param array<string, mixed> $data */
    private function errorOf(array $data): string
    {
        $error = $data['error'] ?? '';
        return is_string($error) ? $error : '';
    }

    private function register(string $address = self::GAME): Response
    {
        return $this->site->post('/register', ['url' => $address]);
    }

    private function unregister(string $address = self::GAME): Response
    {
        return $this->site->post('/unregister', ['url' => $address]);
    }

    private function assertJsonAnswer(Response $response, string $what): void
    {
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'), $what . ': content type');
        $this->assertSame('no-store', $response->header('Cache-Control'), $what . ': never cached');
        $this->assertSame([], $response->cookies, $what . ': no cookie');
    }

    public function testRegisteringAddsTheGameAndAnswers201(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $response = $this->register('https://Game.Example.org/');
        $this->assertSame(201, $response->status, 'status');
        $this->assertJsonAnswer($response, 'added');
        $this->assertSame(['ok' => true, 'status' => 'added', 'name' => 'Ashen Baronies at Dragonroost'], $this->data($response), 'the answer');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null, 'stored under the normalised address');
        $this->assertSame($this->site->now, $game->checkedAt, 'checked now');
        $this->assertSame(1, count($this->site->transport->callsTo('/.well-known/game-listing.json')), 'the listing was read once');
        $this->assertSame(1, count($this->site->transport->callsTo('/favicon.ico')), 'and the icon was tried once');
    }

    public function testNoSessionOrCookieIsStartedAndNoTokenIsNeeded(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $response = $this->register();
        $this->assertSame([], $response->cookies, 'no cookie');
        $this->assertNotContains('Set-Cookie', implode(' ', array_keys($response->headers)), 'no cookie header');
        $this->assertSame(201, $response->status, 'it worked with no token and no cookie');
        foreach (['/register', '/unregister'] as $path) {
            $this->assertSame([], $this->site->post($path, ['url' => 'http://bad'])->cookies, "{$path}: no cookie on an error either");
        }
    }

    public function testTheIconIsFetchedAndStoredOnRegisterAndDeletedOnRemoval(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $this->site->transport->answer(self::GAME . '/favicon.ico', new HttpResponse(200, 'image/png', Images::png(16, 16), null, '"v1"', null));
        $this->assertSame(201, $this->register()->status, 'registered');
        $file = $this->site->iconDir . '/' . IconStore::name(self::GAME) . '.png';
        $this->assertTrue(is_file($file), 'the icon is stored');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null && $game->icon !== null && $game->icon->stored(), 'the row records it');
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $this->assertSame('removed', $this->data($this->unregister())['status'] ?? null, 'unregistered');
        clearstatcache();
        $this->assertSame(false, is_file($file), 'the icon file is deleted with the game');
    }

    public function testRegisteringAgainRefreshesTheEntryAndResetsFailures(): void
    {
        $this->setUpSite();
        $this->site->addGame(['name' => 'First']);
        $this->site->store->markFailure(self::GAME, 'did not answer', $this->site->now);
        $this->assertTrue($this->site->store->find(self::GAME)?->firstFailedAt !== null, 'it is marked as failing');
        $this->site->now += 500;
        $this->site->serve(Fixtures::listing(['name' => 'Second']));
        $response = $this->register();
        $this->assertSame(200, $response->status, 'status');
        $this->assertSame(['ok' => true, 'status' => 'updated', 'name' => 'Second'], $this->data($response), 'the answer');
        $this->assertSame(1, $this->site->store->count(), 'still one game');
        $game = $this->site->store->find(self::GAME);
        $this->assertSame('Second', $game?->listing['name'], 'the new listing is stored');
        $this->assertSame(null, $game?->firstFailedAt, 'failures are reset');
        $this->assertSame(null, $game?->lastError, 'and the last error');
        $this->assertSame($this->site->now, $game?->checkedAt, 'checked now');
    }

    public function testAnInvalidListingIs422AndNamesTheField(): void
    {
        $this->setUpSite();
        $cases = [
            'a field missing' => [Fixtures::ok(['format' => 1]), 'is missing'],
            'html' => [new HttpResponse(200, 'text/html', '<p>hi</p>'), 'application/json'],
            'broken json' => [new HttpResponse(200, 'application/json', '{'), 'not valid JSON'],
            'too big' => [new HttpResponse(0, '', '', HttpResponse::TOO_BIG), '16 KB'],
            'a bad field' => [Fixtures::ok(Fixtures::listing(['language' => 'not a tag!'])), 'language'],
        ];
        foreach ($cases as $label => [$answer, $fragment]) {
            $this->site->transport->answer(Fixtures::fileUrl(), $answer);
            $response = $this->register();
            $this->assertSame(422, $response->status, $label);
            $this->assertJsonAnswer($response, $label);
            $data = $this->data($response);
            $this->assertSame(false, $data['ok'] ?? null, $label . ': not ok');
            $this->assertContains($fragment, $this->errorOf($data), $label . ': the reason');
        }
        $this->assertSame(0, $this->site->store->count(), 'nothing was stored');
    }

    public function testAListingWhoseUrlDoesNotMatchIs422(): void
    {
        $this->setUpSite();
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::ok(Fixtures::listing([], 'https://other.example.org')));
        $response = $this->register();
        $this->assertSame(422, $response->status, 'status');
        $this->assertContains('must be the same', $this->error($response), 'the reason');
        $this->assertSame(0, $this->site->store->count(), 'nothing was stored');
    }

    public function testAGameThatAnswers404IsNotOptedIn(): void
    {
        $this->setUpSite();
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $response = $this->register();
        $this->assertSame(404, $response->status, 'status');
        $this->assertJsonAnswer($response, '404');
        $data = $this->data($response);
        $this->assertSame(false, $data['ok'] ?? null, 'not ok');
        $this->assertContains('listing is off', $this->errorOf($data), 'says why');
        $this->assertSame(0, $this->site->store->count(), 'nothing stored');
    }

    public function testAGameThatCannotBeReadIs502(): void
    {
        $this->setUpSite();
        $cases = [
            'a timeout' => [new HttpResponse(0, '', '', HttpResponse::TIMEOUT), '10 seconds'],
            'refused' => [new HttpResponse(0, '', '', 'connection refused'), 'could not be reached'],
            'a server error' => [Fixtures::status(500), 'status 500'],
            'a redirect' => [Fixtures::status(302), 'redirect'],
            'forbidden' => [Fixtures::status(403), 'status 403'],
        ];
        foreach ($cases as $label => [$answer, $fragment]) {
            $this->site->transport->answer(Fixtures::fileUrl(), $answer);
            $response = $this->register();
            $this->assertSame(502, $response->status, $label);
            $this->assertJsonAnswer($response, $label);
            $this->assertContains($fragment, $this->error($response), $label);
        }
        $this->assertSame(0, $this->site->store->count(), 'nothing was stored');
    }

    public function testABadOrMissingAddressIs400AndNothingIsRequested(): void
    {
        $this->setUpSite();
        foreach (['', 'http://game.example.org', 'https://game.example.org:8443', 'https://user:pw@game.example.org',
            'https://localhost', 'not a url', 'https://game.example.org/?q=1'] as $address) {
            $response = $this->register($address);
            $this->assertSame(400, $response->status, "'{$address}'");
            $this->assertJsonAnswer($response, "'{$address}'");
            $this->assertSame(false, $this->data($response)['ok'] ?? null, "'{$address}': not ok");
        }
        $this->assertSame(400, $this->site->post('/register')->status, 'no field at all');
        $this->assertSame(400, $this->site->post('/register', [])->status, 'an empty post');
        $this->assertSame(0, count($this->site->transport->calls), 'no request was made');
    }

    public function testAHostOnAPrivateNetworkIsNeverRequested(): void
    {
        $this->site = new TestSite($this->listDatabase(), guard: Fixtures::guard(['internal.example.org' => ['10.1.2.3']]));
        $response = $this->register('https://internal.example.org');
        $this->assertSame(502, $response->status, 'status');
        $this->assertContains('private, local or reserved', $this->error($response), 'the reason');
        $this->assertSame(0, count($this->site->transport->calls), 'no request');
        $literal = $this->register('https://127.0.0.1');
        $this->assertSame(502, $literal->status, 'an address that is not public is refused when it is read');
        $this->assertSame(0, count($this->site->transport->calls), 'still no request');
    }

    public function testTheRateLimitIsSharedWithJoinAndCountsOneUse(): void
    {
        $this->setUpSite(rateMax: 3);
        $this->site->serve(Fixtures::listing());
        $this->assertSame(200, $this->site->get('/join', ['url' => self::GAME])->status, 'a join read uses one');
        $this->assertSame(201, $this->register()->status, 'a register uses one');
        $this->assertSame(200, $this->register()->status, 'so does the next');
        $reads = count($this->site->transport->calls);
        $blocked = $this->register();
        $this->assertSame(429, $blocked->status, 'the fourth is refused');
        $this->assertJsonAnswer($blocked, 'limited');
        $this->assertSame(false, $this->data($blocked)['ok'] ?? null, 'not ok');
        $this->assertSame(429, $this->unregister()->status, 'unregister shares the limit');
        $this->assertSame(429, $this->site->get('/join', ['url' => self::GAME])->status, 'and so does join');
        $this->assertSame($reads, count($this->site->transport->calls), 'a refused request makes no outgoing request');
        $this->assertSame(200, $this->site->post('/register', ['url' => self::GAME], [], [], '203.0.113.77')->status, 'another client is not limited');
        $this->site->now += 600;
        $this->assertSame(200, $this->register()->status, 'allowed again in the next window');
    }

    public function testAFullListRefusesNewGamesButStillRefreshesOnesItHas(): void
    {
        $this->setUpSite(maxGames: 1);
        $this->site->serve(Fixtures::listing());
        $this->site->serve(Fixtures::listing([], 'https://second.example.org'));
        $this->assertSame(201, $this->register()->status, 'the first fits');
        $response = $this->register('https://second.example.org');
        $this->assertSame(503, $response->status, 'the second does not');
        $this->assertJsonAnswer($response, 'full');
        $this->assertContains('full', $this->error($response), 'says so');
        $this->assertSame(1, $this->site->store->count(), 'nothing was added');
        $this->assertSame(200, $this->register()->status, 'a game already on the list is refreshed');
    }

    public function testOnlyPostIsAllowed(): void
    {
        $this->setUpSite();
        foreach (['/register', '/unregister'] as $path) {
            foreach (['GET', 'HEAD', 'PUT', 'DELETE', 'PATCH', 'OPTIONS'] as $method) {
                $response = $this->site->request($method, $path);
                $this->assertSame(405, $response->status, "{$method} {$path}");
                $this->assertSame('POST', $response->header('Allow'), "{$method} {$path}: Allow");
            }
            $this->assertSame(404, $this->site->post($path . '/extra', ['url' => self::GAME])->status, "{$path}/extra");
        }
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
    }

    public function testUnregisterRemovesAGameWhoseListingIsGone(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $this->site->addGame([], 'https://other.example.org');
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $response = $this->unregister();
        $this->assertSame(200, $response->status, 'status');
        $this->assertJsonAnswer($response, 'removed');
        $this->assertSame(['ok' => true, 'status' => 'removed'], $this->data($response), 'the answer');
        $this->assertSame(null, $this->site->store->find(self::GAME), 'removed');
        $this->assertTrue($this->site->store->find('https://other.example.org') !== null, 'another game is untouched');
    }

    public function testUnregisterCannotTakeALiveGameOffAndRefreshesIt(): void
    {
        $this->setUpSite();
        $this->site->addGame(['name' => 'Old name']);
        $this->site->store->markFailure(self::GAME, 'did not answer', $this->site->now);
        $this->site->now += 500;
        $this->site->serve(Fixtures::listing(['name' => 'New name']));
        $response = $this->unregister();
        $this->assertSame(200, $response->status, 'status');
        $this->assertJsonAnswer($response, 'still listed');
        $this->assertSame(['ok' => true, 'status' => 'still-listed'], $this->data($response), 'the answer');
        $game = $this->site->store->find(self::GAME);
        $this->assertSame('New name', $game?->listing['name'], 'the entry is refreshed');
        $this->assertSame(null, $game?->firstFailedAt, 'and its failures are reset');
    }

    public function testUnregisterForAGameThatIsNotListed(): void
    {
        $this->setUpSite();
        $response = $this->unregister();
        $this->assertSame(200, $response->status, 'status');
        $this->assertSame(['ok' => true, 'status' => 'not-listed'], $this->data($response), 'the answer');
        $this->assertJsonAnswer($response, 'not listed');
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
    }

    public function testUnregisterKeepsAGameThatCannotBeRead(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $cases = [
            'a server error' => [Fixtures::status(500), 'status 500'],
            'a timeout' => [new HttpResponse(0, '', '', HttpResponse::TIMEOUT), '10 seconds'],
            'a broken listing' => [new HttpResponse(200, 'application/json', '{'), 'not valid JSON'],
        ];
        foreach ($cases as $label => [$answer, $fragment]) {
            $this->site->transport->answer(Fixtures::fileUrl(), $answer);
            $response = $this->unregister();
            $this->assertSame(502, $response->status, $label);
            $this->assertJsonAnswer($response, $label);
            $data = $this->data($response);
            $this->assertSame(false, $data['ok'] ?? null, $label . ': not ok');
            $this->assertContains($fragment, $this->errorOf($data), $label);
            $this->assertTrue($this->site->store->find(self::GAME) !== null, $label . ': a failure is not an opt-out');
        }
    }

    public function testUnregisterWithABadAddressIs400(): void
    {
        $this->setUpSite();
        $this->assertSame(400, $this->unregister('http://game.example.org')->status, 'plain http');
        $this->assertSame(400, $this->site->post('/unregister')->status, 'no address');
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
    }
}
