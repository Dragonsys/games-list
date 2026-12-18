<?php

declare(strict_types=1);

use GamesList\Listing\ListingReader;
use GamesList\Listing\ListingValidator;
use GamesList\Listing\Outcome;
use GamesList\Net\HttpResponse;

final class ListingReaderTest extends TestCase
{
    private FakeTransport $transport;

    /** @param array<string, list<string>> $hosts */
    private function reader(array $hosts = []): ListingReader
    {
        $this->transport = new FakeTransport();
        return new ListingReader($this->transport, Fixtures::guard($hosts), new ListingValidator());
    }

    private function fail(ListingReader $reader, string $address, string $fragment, string $what): void
    {
        $result = $reader->read($address);
        $this->assertSame(Outcome::Failed, $result->outcome, $what . ': outcome (' . $result->reason . ')');
        $this->assertContains($fragment, $result->reason, $what);
    }

    public function testItReadsAListingAtTheFixedAddress(): void
    {
        $reader = $this->reader();
        $listing = Fixtures::listing();
        $this->transport->answer(Fixtures::fileUrl(), Fixtures::ok($listing));
        $result = $reader->read('https://Game.Example.org/');
        $this->assertSame(Outcome::Listed, $result->outcome, 'outcome');
        $this->assertSame($listing, $result->listing, 'the listing');
        $this->assertSame(1, count($this->transport->calls), 'one request');
        $this->assertSame('https://game.example.org/.well-known/game-listing.json', $this->transport->calls[0]['url'], 'the address');
        $this->assertSame('game.example.org', $this->transport->calls[0]['host'], 'the host');
        $this->assertSame([Fixtures::PUBLIC_IP], $this->transport->calls[0]['addresses'], 'the connection is pinned to the checked address');
    }

    public function testItReadsAGameInASubFolder(): void
    {
        $reader = $this->reader();
        $this->transport->answer('https://example.org/game/.well-known/game-listing.json', Fixtures::ok(Fixtures::listing(['icon' => null], 'https://example.org/game')));
        $this->assertSame(Outcome::Listed, $reader->read('https://example.org/game/')->outcome, 'outcome');
    }

    public function testTheUserAgentIsTheOneTheProtocolNames(): void
    {
        $this->assertSame('GameList/1 (+https://games.dragonsys.org)', ListingReader::USER_AGENT, 'user agent');
        $this->assertSame(16384, ListingReader::MAX_BYTES, 'size limit');
        $this->assertSame(10, ListingReader::TIMEOUT, 'timeout');
    }

    public function testA404MeansTheGameHasOptedOut(): void
    {
        $reader = $this->reader();
        $this->transport->answer(Fixtures::fileUrl(), Fixtures::status(404));
        $this->assertSame(Outcome::Gone, $reader->read('https://game.example.org')->outcome, 'outcome');
    }

    public function testRedirectsAreNotFollowed(): void
    {
        foreach ([301, 302, 303, 307, 308] as $status) {
            $reader = $this->reader();
            $this->transport->answer(Fixtures::fileUrl(), new HttpResponse($status, 'text/html', ''));
            $this->fail($reader, 'https://game.example.org', 'redirect', "status {$status}");
            $this->assertSame(1, count($this->transport->calls), 'no second request');
        }
    }

    public function testOtherStatusesAreFailures(): void
    {
        foreach ([201, 204, 401, 403, 410, 429, 500, 503] as $status) {
            $reader = $this->reader();
            $this->transport->answer(Fixtures::fileUrl(), new HttpResponse($status, 'application/json', json_encode(Fixtures::listing(), JSON_THROW_ON_ERROR)));
            $this->fail($reader, 'https://game.example.org', "status {$status}", "status {$status}");
        }
    }

    public function testTheAnswerMustBeJson(): void
    {
        $body = json_encode(Fixtures::listing(), JSON_THROW_ON_ERROR);
        foreach (['text/html', 'text/plain', '', 'application/xml', 'application/jsonp', 'application/json; charset=iso-8859-1', 'application/json; charset="latin1"'] as $type) {
            $reader = $this->reader();
            $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, $type, $body));
            $this->fail($reader, 'https://game.example.org', 'application/json', "type {$type}");
        }
        foreach (['application/json', 'application/json; charset=utf-8', 'Application/JSON; Charset=UTF-8', 'application/json;charset="utf-8"'] as $type) {
            $reader = $this->reader();
            $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, $type, $body));
            $this->assertSame(Outcome::Listed, $reader->read('https://game.example.org')->outcome, "type {$type}");
        }
    }

    public function testABrokenBodyIsAFailure(): void
    {
        $bodies = [
            'not json at all', '', '{"format": 1', "\xEF\xBB\xBF" . '{"format":1}', str_repeat('[', 40) . str_repeat(']', 40),
            '"just a string"', '[1,2]', '{}', 'null', "{\"format\":1,\"name\":\"\xFF\"}",
        ];
        foreach ($bodies as $body) {
            $reader = $this->reader();
            $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, 'application/json', $body));
            $this->assertSame(Outcome::Failed, $reader->read('https://game.example.org')->outcome, 'body ' . substr($body, 0, 20));
        }
        $reader = $this->reader();
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, 'application/json', '{"format": 1'));
        $this->fail($reader, 'https://game.example.org', 'not valid JSON', 'a cut-off file');
    }

    public function testALargeListingIsRefusedWhateverTheTransportDid(): void
    {
        $reader = $this->reader();
        $big = Fixtures::listing(['description' => 'x']);
        $body = json_encode($big, JSON_THROW_ON_ERROR);
        $body .= str_repeat(' ', ListingReader::MAX_BYTES - strlen($body) + 1);
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, 'application/json', $body));
        $this->fail($reader, 'https://game.example.org', '16 KB', 'one byte over');
        $exact = json_encode($big, JSON_THROW_ON_ERROR);
        $exact .= str_repeat(' ', ListingReader::MAX_BYTES - strlen($exact));
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, 'application/json', $exact));
        $this->assertSame(Outcome::Listed, $reader->read('https://game.example.org')->outcome, 'exactly 16 KB is read');
    }

    public function testTransportErrorsBecomeReasons(): void
    {
        $reader = $this->reader();
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(0, '', '', HttpResponse::TIMEOUT));
        $this->fail($reader, 'https://game.example.org', '10 seconds', 'timeout');
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(200, 'application/json', '{"format":', HttpResponse::TOO_BIG));
        $this->fail($reader, 'https://game.example.org', '16 KB', 'too big, as the transport cut it off');
        $this->transport->answer(Fixtures::fileUrl(), new HttpResponse(0, '', '', 'SSL certificate problem'));
        $this->fail($reader, 'https://game.example.org', 'SSL certificate problem', 'a certificate error');
    }

    public function testAListingForAnotherAddressIsRefused(): void
    {
        $reader = $this->reader();
        $this->transport->answer(Fixtures::fileUrl(), Fixtures::ok(Fixtures::listing([], 'https://elsewhere.example.org')));
        $this->fail($reader, 'https://game.example.org', 'must be the same', 'a copied listing');
    }

    public function testAnInvalidListingGivesTheFieldThatIsWrong(): void
    {
        $reader = $this->reader();
        $this->transport->answer(Fixtures::fileUrl(), Fixtures::ok(Fixtures::listing(['players' => 3, 'active_players' => 9])));
        $this->fail($reader, 'https://game.example.org', 'active_players', 'active more than players');
    }

    public function testNothingIsRequestedFromAPrivateAddress(): void
    {
        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '192.168.1.1', '::1', '::ffff:10.0.0.1', 'fe80::1', 'fd00::1'] as $ip) {
            $reader = $this->reader(['private.example.org' => [$ip]]);
            $this->transport->answer('https://private.example.org' . ListingReader::PATH, Fixtures::ok(Fixtures::listing([], 'https://private.example.org')));
            $this->fail($reader, 'https://private.example.org', 'private, local or reserved', $ip);
            $this->assertSame(0, count($this->transport->calls), "no request to {$ip}");
        }
        $reader = $this->reader(['mixed.example.org' => ['93.184.216.34', '10.0.0.1']]);
        $this->fail($reader, 'https://mixed.example.org', 'private, local or reserved', 'one private answer among public ones');
        $this->assertSame(0, count($this->transport->calls), 'no request to a mixed host');
    }

    public function testAddressesTheListWillNotReadAreNeverRequested(): void
    {
        $reader = $this->reader();
        foreach (['http://game.example.org', 'https://game.example.org:8443', 'https://u:p@game.example.org', 'https://127.0.0.1', 'https://localhost',
            'https://[::1]', 'https://game.example.org/?x=1', 'https://2130706433', 'game.example.org', ''] as $address) {
            $result = $reader->read($address);
            $this->assertSame(Outcome::Failed, $result->outcome, "address {$address}");
        }
        $this->assertSame(0, count($this->transport->calls), 'no request was made');
    }
}
