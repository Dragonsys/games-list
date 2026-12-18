<?php

declare(strict_types=1);

use GamesList\Http\Response;
use GamesList\Net\HttpResponse;

final class JoinTest extends TestCase
{
    private const string GAME = 'https://game.example.org';

    private TestSite $site;

    private function setUpSite(int $rateMax = 20, int $maxGames = 100): void
    {
        $this->site = new TestSite($this->listDatabase(), ['max_games' => $maxGames], rateMax: $rateMax);
    }

    /** The token in the form of a join page. */
    private function token(Response $page): string
    {
        preg_match('/name="csrf" value="([a-f0-9]{32})"/', $page->body, $m);
        return $m[1] ?? throw new RuntimeException('the form has no token');
    }

    /** Opens the join page for a game, and posts its form the way a browser would. */
    private function join(string $address = self::GAME, ?string $token = null, ?string $cookie = null): Response
    {
        $page = $this->site->get('/join', ['url' => $address]);
        $token ??= $this->token($page);
        return $this->site->post('/join', ['url' => $address, 'csrf' => $token], [\GamesList\Web\Csrf::COOKIE => $cookie ?? $token]);
    }

    public function testTheJoinPageWithNoAddressAsksForOne(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/join');
        $this->assertSame(200, $response->status, 'status');
        $this->assertContains('<form class="address" method="get" action="/join">', $response->body, 'a form');
        $this->assertContains('name="url"', $response->body, 'the address field');
        $this->assertSame(0, count($this->site->transport->calls), 'nothing was read');
        $this->assertSame([], $response->cookies, 'no cookie yet');
        $this->assertContains('noindex', $response->body, 'not for search engines');
    }

    public function testAValidGameIsShownAsPlayersWillSeeItAndNothingIsStored(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $response = $this->site->get('/join', ['url' => 'https://Game.Example.org/']);
        $this->assertSame(200, $response->status, 'status');
        $this->assertContains('This is the entry as players will see it.', $response->body, 'what it is');
        $this->assertContains('<a class="game-link" href="https://game.example.org"', $response->body, 'the entry');
        $this->assertContains('Ashen Baronies', $response->body, 'its game');
        $this->assertContains('<form class="join" method="post" action="/join">', $response->body, 'a post form');
        $this->assertContains('<button type="submit">Add this game</button>', $response->body, 'the button');
        $this->assertContains('<input type="hidden" name="url" value="https://game.example.org">', $response->body, 'the normalised address');
        $this->assertContains('href="/look/realmforge/style.css', $response->body, 'in its look');
        $this->assertSame(0, $this->site->store->count(), 'a GET stores nothing');
        $this->assertSame(1, count($this->site->transport->calls), 'it read the listing once');
    }

    public function testTheFormCarriesATokenThatIsAlsoInAnHttpOnlyCookie(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $response = $this->site->get('/join', ['url' => self::GAME]);
        $token = $this->token($response);
        $this->assertSame(1, count($response->cookies), 'one cookie');
        $cookie = $response->cookies[0];
        $this->assertTrue(str_starts_with($cookie, 'gl_csrf=' . $token . ';'), 'it holds the token');
        foreach (['Path=/join', 'HttpOnly', 'SameSite=Strict', 'Secure', 'Max-Age='] as $part) {
            $this->assertContains($part, $cookie, "cookie: {$part}");
        }
        $plain = $this->site->get('/join', ['url' => self::GAME], [], false);
        $this->assertNotContains('Secure', $plain->cookies[0], 'no Secure flag on a plain http request (local runs)');
        $again = $this->site->get('/join', ['url' => self::GAME], ['gl_csrf' => $token]);
        $this->assertSame([], $again->cookies, 'a visitor who has the cookie is not sent another');
        $this->assertSame($token, $this->token($again), 'and gets the same token');
        $forged = $this->site->get('/join', ['url' => self::GAME], ['gl_csrf' => '<script>']);
        $this->assertSame(1, count($forged->cookies), 'a cookie that is not a token is replaced');
    }

    public function testPostingTheFormAddsTheGame(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $response = $this->join();
        $this->assertSame(200, $response->status, 'status (' . substr($response->body, 0, 100) . ')');
        $this->assertContains('is on the list', $response->body, 'said so');
        $this->assertContains('href="/realmforge"', $response->body, 'links to its view');
        $game = $this->site->store->find(self::GAME);
        $this->assertTrue($game !== null, 'stored');
        $this->assertSame('Ashen Baronies at Dragonroost', $game->listing['name'], 'its listing');
        $this->assertSame($this->site->now, $game->checkedAt, 'checked now');
        $this->assertSame(2, count($this->site->transport->callsTo('/.well-known/game-listing.json')), 'the post read the listing again');
        $this->assertSame(1, count($this->site->transport->callsTo('/favicon.ico')), 'and tried the icon once (the fake has none, which does not stop the join)');
    }

    public function testAPostWithoutTheTokenAddsNothing(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $token = $this->token($this->site->get('/join', ['url' => self::GAME]));
        $cases = [
            'no cookie, no field' => [[], []],
            'a field and no cookie' => [['csrf' => $token], []],
            'a cookie and no field' => [[], ['gl_csrf' => $token]],
            'another token' => [['csrf' => str_repeat('a', 32)], ['gl_csrf' => $token]],
            'an empty token' => [['csrf' => ''], ['gl_csrf' => '']],
            'a token that is not hex' => [['csrf' => 'zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz'], ['gl_csrf' => 'zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz']],
            'a longer token' => [['csrf' => $token . 'aa'], ['gl_csrf' => $token . 'aa']],
        ];
        $reads = count($this->site->transport->calls);
        foreach ($cases as $label => [$post, $cookies]) {
            $response = $this->site->post('/join', ['url' => self::GAME] + $post, $cookies);
            $this->assertSame(403, $response->status, $label);
            $this->assertContains('expired', $response->body, $label . ': says so');
        }
        $this->assertSame(0, $this->site->store->count(), 'nothing was stored');
        $this->assertSame($reads, count($this->site->transport->calls), 'and nothing was read');
    }

    public function testThePostReadsTheListingAgain(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing());
        $token = $this->token($this->site->get('/join', ['url' => self::GAME]));
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $response = $this->site->post('/join', ['url' => self::GAME, 'csrf' => $token], ['gl_csrf' => $token]);
        $this->assertSame(422, $response->status, 'the listing went away between the page and the post');
        $this->assertSame(0, $this->site->store->count(), 'so nothing is stored');
        $this->site->serve(Fixtures::listing(['name' => 'Changed']));
        $this->site->post('/join', ['url' => self::GAME, 'csrf' => $token], ['gl_csrf' => $token]);
        $game = $this->site->store->find(self::GAME);
        $this->assertSame('Changed', $game?->listing['name'], 'what is stored is what the game says at the post');
    }

    public function testJoiningAgainRefreshesTheEntry(): void
    {
        $this->setUpSite();
        $this->site->serve(Fixtures::listing(['name' => 'First']));
        $this->join();
        $this->site->now += 500;
        $this->site->serve(Fixtures::listing(['name' => 'Second']));
        $page = $this->site->get('/join', ['url' => self::GAME]);
        $this->assertContains('already on the list', $page->body, 'the page says so');
        $this->join();
        $this->assertSame(1, $this->site->store->count(), 'still one game');
        $this->assertSame('Second', $this->site->store->find(self::GAME)?->listing['name'], 'refreshed');
    }

    public function testAGameThatCannotBeAddedSaysWhy(): void
    {
        $this->setUpSite();
        $address = 'https://game.example.org';
        $cases = [
            'no file' => [Fixtures::status(404), 'answers 404'],
            'html' => [new HttpResponse(200, 'text/html', '<p>hi</p>'), 'application/json'],
            'broken json' => [new HttpResponse(200, 'application/json', '{'), 'not valid JSON'],
            'a field missing' => [Fixtures::ok(['format' => 1]), 'is missing'],
            'the wrong url' => [Fixtures::ok(Fixtures::listing([], 'https://other.example.org')), 'must be the same'],
            'a redirect' => [Fixtures::status(302), 'redirect'],
            'a server error' => [Fixtures::status(500), 'status 500'],
            'a timeout' => [new HttpResponse(0, '', '', HttpResponse::TIMEOUT), '10 seconds'],
            'too big' => [new HttpResponse(0, '', '', HttpResponse::TOO_BIG), '16 KB'],
        ];
        foreach ($cases as $label => [$answer, $fragment]) {
            $this->site->transport->answer(Fixtures::fileUrl(), $answer);
            $response = $this->site->get('/join', ['url' => $address]);
            $this->assertSame(422, $response->status, $label);
            $this->assertContains($fragment, $response->body, $label);
            $this->assertContains('GAME_LIST.md', $response->body, $label . ': links the protocol');
            $this->assertNotContains('Add this game', $response->body, $label . ': no button');
            $this->assertSame([], $response->cookies, $label . ': no cookie');
        }
        $this->assertSame(0, $this->site->store->count(), 'nothing stored');
    }

    public function testAddressesThatAreRefusedAreNotRead(): void
    {
        $this->setUpSite();
        foreach (['http://game.example.org', 'https://game.example.org:8443', 'https://user:pw@game.example.org', 'https://127.0.0.1',
            'https://localhost', 'https://[::1]', 'ftp://x.example.org', 'javascript:alert(1)', 'not a url', 'https://game.example.org/?q=1'] as $address) {
            $response = $this->site->get('/join', ['url' => $address]);
            $this->assertSame(422, $response->status, $address);
            $this->assertNotContains('Add this game', $response->body, $address);
        }
        $this->assertSame(0, count($this->site->transport->calls), 'no request was made');
    }

    public function testAnAddressThatPointsToAPrivateNetworkIsNeverRequested(): void
    {
        $this->site = new TestSite($this->listDatabase(), guard: Fixtures::guard(['internal.example.org' => ['10.1.2.3'], 'meta.example.org' => ['169.254.169.254']]));
        foreach (['internal', 'meta'] as $host) {
            $response = $this->site->get('/join', ['url' => "https://{$host}.example.org"]);
            $this->assertSame(422, $response->status, $host);
            $this->assertContains('private, local or reserved', $response->body, $host);
        }
        $this->assertSame(0, count($this->site->transport->calls), 'no request');
    }

    public function testNothingFromTheAddressIsInjectedIntoThePage(): void
    {
        $this->setUpSite();
        $bad = 'https://x.example.org/"><script>alert(1)</script>';
        $body = $this->site->get('/join', ['url' => $bad])->body;
        $this->assertNotContains('<script>alert', $body, 'escaped');
        $leave = $this->site->get('/leave', ['url' => $bad])->body;
        $this->assertNotContains('<script>alert', $leave, 'escaped on the leave page');
    }

    public function testTheListRefusesNewGamesWhenFull(): void
    {
        $this->setUpSite(maxGames: 1);
        $this->site->serve(Fixtures::listing());
        $this->site->serve(Fixtures::listing([], 'https://second.example.org'));
        $this->join();
        $this->assertSame(1, $this->site->store->count(), 'the first fits');
        $response = $this->join('https://second.example.org');
        $this->assertSame(503, $response->status, 'the second does not');
        $this->assertContains('full', $response->body, 'says so');
        $this->assertSame(1, $this->site->store->count(), 'nothing was added');
        $this->assertSame(200, $this->join()->status, 'a game already on the list can still be refreshed');
    }

    public function testJoinAndLeaveReadsAreRateLimitedPerClient(): void
    {
        $this->setUpSite(rateMax: 3);
        $this->site->serve(Fixtures::listing());
        foreach ([1, 2, 3] as $n) {
            $this->assertSame(200, $this->site->get('/join', ['url' => self::GAME])->status, "read {$n}");
        }
        $reads = count($this->site->transport->calls);
        $blocked = $this->site->get('/join', ['url' => self::GAME]);
        $this->assertSame(429, $blocked->status, 'the fourth is refused');
        $this->assertContains('Too many requests', $blocked->body, 'says so');
        $this->assertSame(429, $this->site->get('/leave', ['url' => self::GAME])->status, 'leave shares the limit');
        $this->assertSame(429, $this->site->post('/join', ['url' => self::GAME, 'csrf' => str_repeat('a', 32)], ['gl_csrf' => str_repeat('a', 32)])->status, 'and so does the post');
        $this->assertSame($reads, count($this->site->transport->calls), 'a refused request makes no outgoing request');
        $this->assertSame(200, $this->site->get('/join')->status, 'the empty form is not counted');
        $this->site->now += 600;
        $this->assertSame(200, $this->site->get('/join', ['url' => self::GAME])->status, 'allowed again in the next window');
    }

    public function testLeaveWithNoAddressAsksForOne(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/leave');
        $this->assertSame(200, $response->status, 'status');
        $this->assertContains('<form class="address" method="get" action="/leave">', $response->body, 'a form');
        $this->assertSame(0, count($this->site->transport->calls), 'nothing read');
    }

    public function testLeaveRemovesAGameWhoseListingIsGone(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $this->site->addGame([], 'https://other.example.org');
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $response = $this->site->get('/leave', ['url' => self::GAME]);
        $this->assertSame(200, $response->status, 'status');
        $this->assertContains('has been removed from the list', $response->body, 'said so');
        $this->assertSame(null, $this->site->store->find(self::GAME), 'removed');
        $this->assertTrue($this->site->store->find('https://other.example.org') !== null, 'another game is untouched');
        $this->assertSame([], $response->cookies, 'no cookie');
    }

    public function testLeaveKeepsAGameThatIsStillOptedIn(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $response = $this->site->get('/leave', ['url' => self::GAME]);
        $this->assertSame(200, $response->status, 'status');
        $this->assertContains('still publishes its listing', $response->body, 'says it is still opted in');
        $this->assertContains('/leave?url=https%3A%2F%2Fgame.example.org', $response->body, 'offers to check again');
        $this->assertTrue($this->site->store->find(self::GAME) !== null, 'still listed');
    }

    public function testLeaveKeepsAGameThatDoesNotAnswerAndSaysWhatHappensNext(): void
    {
        $this->setUpSite();
        $this->site->addGame();
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(500));
        $response = $this->site->get('/leave', ['url' => self::GAME]);
        $this->assertSame(422, $response->status, 'status');
        $this->assertContains('status 500', $response->body, 'the reason');
        $this->assertContains('removed after 3 days', $response->body, 'what happens next');
        $this->assertTrue($this->site->store->find(self::GAME) !== null, 'a failure is not an opt-out');
    }

    public function testLeaveForAGameThatIsNotListed(): void
    {
        $this->setUpSite();
        $this->site->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $response = $this->site->get('/leave', ['url' => self::GAME]);
        $this->assertContains('not on the list', $response->body, 'says so');
        $this->assertSame(200, $response->status, 'status');
    }

    public function testLeaveWithABadAddressSaysSo(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/leave', ['url' => 'http://game.example.org']);
        $this->assertSame(422, $response->status, 'status');
        $this->assertContains('Only https', $response->body, 'the reason');
        $this->assertNotContains('Try again', $response->body, 'no add-a-game link on the leave page');
    }
}
