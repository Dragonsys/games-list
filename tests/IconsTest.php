<?php

declare(strict_types=1);

use GamesList\Icon\IconProblem;
use GamesList\Icon\IconState;
use GamesList\Icon\IconStore;
use GamesList\Icon\Icons;
use GamesList\Net\HttpResponse;

final class IconsTest extends TestCase
{
    private const string GAME = 'https://game.example.org';
    private const string ICON = 'https://game.example.org/favicon.ico';
    private const int NOW = 1_800_000_000;
    private const int DAY = 86400;

    private FakeTransport $transport;
    private IconStore $store;
    private Icons $icons;
    private string $dir;

    /** @param array<string, list<string>> $hosts */
    private function setUpIcons(array $hosts = []): void
    {
        $this->transport = new FakeTransport();
        $this->dir = $this->tempTree([])  . '/icons';
        $this->store = new IconStore($this->dir);
        $this->icons = new Icons($this->transport, Fixtures::guard($hosts), $this->store, 7);
    }

    private function serve(string $bytes, ?string $etag = '"v1"', ?string $modified = 'Mon, 01 Jan 2026 00:00:00 GMT', string $url = self::ICON): void
    {
        $this->transport->answer($url, new HttpResponse(200, 'image/png', $bytes, null, $etag, $modified));
    }

    private function sync(?string $icon = self::ICON, ?IconState $current = null, int $now = self::NOW): ?IconState
    {
        return $this->icons->sync(self::GAME, $icon, $current, $now);
    }

    private function stored(): string
    {
        $bytes = $this->store->read(IconStore::name(self::GAME) . '.png');
        $this->assertTrue($bytes !== null, 'the icon file exists');
        return $bytes;
    }

    private function failed(?IconState $state, string $fragment, string $what): void
    {
        $this->assertTrue($state !== null && !$state->stored(), $what . ': no icon stored');
        $this->assertContains($fragment, (string) $state->error, $what . ': the reason is kept');
        $this->assertSame(false, $this->store->has(self::GAME), $what . ': no file');
    }

    public function testTheIconIsFetchedOnceAndStoredAs64By64Png(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16, [10, 20, 30]));
        $state = $this->sync();
        $this->assertTrue($state !== null && $state->stored(), 'stored');
        $this->assertSame(self::ICON, $state->src, 'where it came from');
        $this->assertSame('"v1"', $state->etag, 'the ETag');
        $this->assertSame('Mon, 01 Jan 2026 00:00:00 GMT', $state->modified, 'Last-Modified');
        $this->assertSame(self::NOW, $state->checkedAt, 'when');
        $this->assertSame(null, $state->error, 'no error');
        $this->assertSame(hash('sha256', $this->stored()), $state->hash, 'the hash is of the stored file');
        $info = getimagesizefromstring($this->stored());
        $this->assertTrue($info !== false && $info[0] === 64 && $info[1] === 64 && $info[2] === IMAGETYPE_PNG, 'a 64x64 PNG');
        $this->assertSame([10, 20, 30, 255], Images::pixel($this->stored(), 32, 32), 'cleaned from the original');
    }

    public function testTheFetchIsGuardedLikeAListingRead(): void
    {
        $this->setUpIcons(['game.example.org' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946']]);
        $this->serve(Images::png(16, 16));
        $this->sync();
        $this->assertSame(1, count($this->transport->calls), 'one request');
        $call = $this->transport->calls[0];
        $this->assertSame(self::ICON, $call['url'], 'the icon address');
        $this->assertSame('game.example.org', $call['host'], 'the host');
        $this->assertSame(['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'], $call['addresses'], 'pinned to the checked addresses');
        $this->assertSame(65536, $call['maxBytes'], 'the 64 KB limit');
        $this->assertSame(['Accept: image/png, image/*'], $call['headers'], 'no conditional header on a first fetch');
    }

    public function testNoRefetchWhileItIsFreshAndTheSameAddress(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16));
        $first = $this->sync();
        $this->assertSame($first, $this->sync(self::ICON, $first, self::NOW + 3600), 'an hour later: the same state');
        $this->assertSame($first, $this->sync(self::ICON, $first, self::NOW + 6 * self::DAY), 'six days later: still the same');
        $this->assertSame(1, count($this->transport->calls), 'only the first fetch went out');
    }

    public function testAChangedAddressIsFetchedAndOverwritesTheFile(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16, [255, 0, 0]));
        $first = $this->sync();
        $other = 'https://game.example.org/img/new.png';
        $this->serve(Images::png(16, 16, [0, 0, 255]), '"b"', null, $other);
        $second = $this->sync($other, $first, self::NOW + 60);
        $this->assertTrue($first !== null && $second !== null && $second->src === $other && $second->hash !== $first->hash, 'new source, new hash');
        $this->assertSame([0, 0, 255, 255], Images::pixel($this->stored(), 32, 32), 'the file was overwritten');
        $this->assertSame(['Accept: image/png, image/*'], $this->transport->calls[1]['headers'], 'a changed address is not a conditional request');
        $this->assertSame([IconStore::name(self::GAME) . '.png'], $this->files(), 'only the one file, no temporary left behind');
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_values(array_diff(scandir($this->dir) ?: [], ['.', '..']));
    }

    public function testAMissingFileIsFetchedAgain(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16));
        $first = $this->sync();
        unlink($this->dir . '/' . IconStore::name(self::GAME) . '.png');
        $second = $this->sync(self::ICON, $first, self::NOW + 60);
        $this->assertTrue($second !== null && $second->stored() && $this->store->has(self::GAME), 'back in place');
        $this->assertSame(2, count($this->transport->calls), 'fetched again');
        $this->assertSame(['Accept: image/png, image/*'], $this->transport->calls[1]['headers'], 'unconditionally');
    }

    public function testAfterAWeekTheRecheckIsConditionalAnd304KeepsTheFile(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16, [1, 2, 3]));
        $first = $this->sync();
        $before = $this->stored();
        $this->transport->answer(self::ICON, new HttpResponse(304, '', ''));
        $later = self::NOW + 7 * self::DAY;
        $second = $this->sync(self::ICON, $first, $later);
        $this->assertSame(['Accept: image/png, image/*', 'If-None-Match: "v1"', 'If-Modified-Since: Mon, 01 Jan 2026 00:00:00 GMT'], $this->transport->calls[1]['headers'], 'both validators go back');
        $this->assertTrue($first !== null && $second !== null && $second->hash === $first->hash, 'same picture');
        $this->assertSame($later, $second->checkedAt, 'checked again');
        $this->assertSame('"v1"', $second->etag, 'the validators are kept');
        $this->assertSame($before, $this->stored(), 'the file is untouched');
        $this->assertSame($second, $this->sync(self::ICON, $second, $later + 3600), 'and not asked again for another week');
    }

    public function testAfterAWeekA200ReplacesTheIcon(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16, [1, 2, 3]));
        $first = $this->sync();
        $this->serve(Images::png(16, 16, [9, 8, 7]), '"v2"', 'Tue, 02 Feb 2027 00:00:00 GMT');
        $second = $this->sync(self::ICON, $first, self::NOW + 8 * self::DAY);
        $this->assertTrue($first !== null && $second !== null && $second->hash !== $first->hash, 'a new hash');
        $this->assertSame('"v2"', $second->etag, 'the new ETag');
        $this->assertSame('Tue, 02 Feb 2027 00:00:00 GMT', $second->modified, 'the new Last-Modified');
        $this->assertSame([9, 8, 7, 255], Images::pixel($this->stored(), 32, 32), 'the file holds the new picture');
    }

    public function testAServerWithNoValidatorsIsRecheckedWithAPlainRequest(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16), null, null);
        $first = $this->sync();
        $this->sync(self::ICON, $first, self::NOW + 8 * self::DAY);
        $this->assertSame(['Accept: image/png, image/*'], $this->transport->calls[1]['headers'], 'nothing to send back');
    }

    public function testAFailedRecheckKeepsTheStoredIconAndRecordsTheReason(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16));
        $first = $this->sync();
        $before = $this->stored();
        $this->transport->answer(self::ICON, new HttpResponse(500, 'text/html', 'oops'));
        $second = $this->sync(self::ICON, $first, self::NOW + 8 * self::DAY);
        $this->assertTrue($first !== null && $second !== null && $second->hash === $first->hash, 'still has its icon');
        $this->assertContains('status 500', (string) $second->error, 'the reason');
        $this->assertSame($before, $this->stored(), 'the file stays');
    }

    public function testAFailedFirstFetchLeavesNoIconAndWaitsADayBeforeTryingAgain(): void
    {
        $this->setUpIcons();
        $this->transport->answer(self::ICON, new HttpResponse(404, 'text/html', ''));
        $first = $this->sync();
        $this->failed($first, 'status 404', 'a 404');
        $this->assertSame($first, $this->sync(self::ICON, $first, self::NOW + 3600), 'an hour later: not tried again');
        $this->assertSame(1, count($this->transport->calls), 'one request');
        $this->serve(Images::png(16, 16));
        $third = $this->sync(self::ICON, $first, self::NOW + self::DAY);
        $this->assertTrue($third !== null && $third->stored() && $third->error === null, 'a day later it is tried again and works');
    }

    public function testAChangedAddressThatFailsDropsTheOldPicture(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16));
        $first = $this->sync();
        $other = 'https://game.example.org/gone.png';
        $this->transport->answer($other, new HttpResponse(404, '', ''));
        $this->failed($this->sync($other, $first, self::NOW + 60), 'status 404', 'the new address fails');
    }

    public function testEveryWayAFetchCanFailIsReportedAndNeverThrown(): void
    {
        $cases = [
            'redirect' => [new HttpResponse(302, '', ''), 'no redirect'],
            'status' => [new HttpResponse(503, '', ''), 'status 503'],
            'timeout' => [new HttpResponse(0, '', '', HttpResponse::TIMEOUT), 'did not arrive within 10 seconds'],
            'too big' => [new HttpResponse(0, '', '', HttpResponse::TOO_BIG), 'larger than 64 KB'],
            'unreachable' => [new HttpResponse(0, '', '', 'connection refused'), 'connection refused'],
            'not an image' => [new HttpResponse(200, 'text/html', '<html>Hi</html>'), 'not an image'],
            'a huge picture' => [new HttpResponse(200, 'image/png', Images::png(1025, 4)), '1025x4 pixels'],
            'body over the limit' => [new HttpResponse(200, 'image/png', str_repeat('x', 65537)), 'larger than 64 KB'],
        ];
        foreach ($cases as $what => [$answer, $fragment]) {
            $this->setUpIcons();
            $this->transport->answer(self::ICON, $answer);
            $this->failed($this->sync(), $fragment, $what);
        }
    }

    public function testOnlyAnHttpsAddressOnTheGamesOwnHostAtPort443IsFetched(): void
    {
        $bad = [
            'another host' => 'https://cdn.example.net/icon.png',
            'plain http' => 'http://game.example.org/favicon.ico',
            'another port' => 'https://game.example.org:8443/favicon.ico',
            'a user name' => 'https://user@game.example.org/favicon.ico',
            'a subdomain' => 'https://img.game.example.org/favicon.ico',
        ];
        foreach ($bad as $what => $address) {
            $this->setUpIcons();
            $this->serve(Images::png(16, 16), '"x"', null, $address);
            $this->failed($this->sync($address), 'own host', $what);
            $this->assertSame(0, count($this->transport->calls), $what . ': no request was made');
        }
    }

    public function testAHostOnAPrivateAddressIsNotFetched(): void
    {
        $this->setUpIcons(['game.example.org' => ['10.0.0.5']]);
        $this->serve(Images::png(16, 16));
        $this->failed($this->sync(), 'private, local or reserved', 'a private address');
        $this->assertSame(0, count($this->transport->calls), 'no request');
    }

    public function testNoIconInTheListingRemovesTheStoredOne(): void
    {
        $this->setUpIcons();
        $this->serve(Images::png(16, 16));
        $first = $this->sync();
        $this->assertSame(null, $this->sync(null, $first, self::NOW + 60), 'no state');
        $this->assertSame(false, $this->store->has(self::GAME), 'and no file');
    }

    public function testAnUnwritableFolderCountsAsAFailedIconNotAnError(): void
    {
        $this->setUpIcons();
        $blocker = $this->tempTree(['file' => 'x']) . '/file';
        $icons = new Icons($this->transport, Fixtures::guard(), new IconStore($blocker . '/icons'), 7);
        $this->serve(Images::png(16, 16));
        $state = $icons->sync(self::GAME, self::ICON, null, self::NOW);
        $this->assertTrue($state !== null && !$state->stored() && $state->error !== null, 'failed with a reason: ' . ($state->error ?? ''));
    }

    public function testTheStoreNamesFilesByAHashAndWritesAtomically(): void
    {
        $this->setUpIcons();
        $name = IconStore::name(self::GAME);
        $this->assertSame(substr(hash('sha256', self::GAME), 0, 32), $name, 'the first 32 hex digits of the SHA-256 of the address');
        $this->assertSame(1, preg_match('/^[0-9a-f]{32}$/D', $name), 'hex');
        $this->store->write(self::GAME, 'one');
        $this->store->write(self::GAME, 'two');
        $this->assertSame('two', $this->store->read($name . '.png'), 'overwritten');
        $this->assertSame([$name . '.png'], $this->files(), 'no temporary files left');
        $this->assertSame(null, $this->store->read('../' . $name . '.png'), 'no path tricks');
        $this->assertSame(null, $this->store->read(strtoupper($name) . '.png'), 'upper case is not a name');
        $this->assertSame(null, $this->store->read(substr($name, 1) . '.png'), 'too short');
        $this->assertSame(null, $this->store->read($name . '.png.php'), 'another extension');
        $this->store->delete(self::GAME);
        $this->assertSame([], $this->files(), 'deleted');
        $this->store->delete(self::GAME);
        $this->assertThrows(fn() => (new IconStore($this->tempTree(['f' => 'x']) . '/f/icons'))->write(self::GAME, 'x'), IconProblem::class, 'cannot be created', 'a folder that cannot exist');
    }
}
