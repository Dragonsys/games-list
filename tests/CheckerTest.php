<?php

declare(strict_types=1);

use GamesList\Listing\ListingValidator;
use GamesList\Net\HttpResponse;

final class CheckerTest extends TestCase
{
    private const int DAY = 86400;

    private TestSite $site;

    private function setUpSite(): void
    {
        $this->site = new TestSite($this->listDatabase());
    }

    private function url(string $name): string
    {
        return "https://{$name}.example.org";
    }

    /** @return list<string> */
    private function listed(): array
    {
        $urls = array_map(static fn($g) => $g->url, $this->site->store->oldestFirst());
        sort($urls);
        return $urls;
    }

    public function testAGoodReadUpdatesTheListingAndTheTimeOfTheCheck(): void
    {
        $this->setUpSite();
        $this->site->addGame(['name' => 'Old name', 'players' => 3, 'active_players' => 1], $this->url('a'));
        $this->site->now += 3600;
        $this->site->serve(Fixtures::listing(['name' => 'New name', 'players' => 9, 'active_players' => 4], $this->url('a')));
        $summary = $this->site->checker->run();
        $this->assertTrue($summary !== null, 'it ran');
        $game = $this->site->store->find($this->url('a'));
        $this->assertTrue($game !== null, 'still listed');
        $this->assertSame('New name', $game->listing['name'], 'the new name');
        $this->assertSame(9, $game->listing['players'], 'the new count');
        $this->assertSame($this->site->now, $game->checkedAt, 'last checked');
        $this->assertSame($this->site->now - 3600, $game->joinedAt, 'joined time kept');
        $this->assertSame('checked 1, updated 1, marked not answering 0, removed 0, left for next run 0', $summary->line(), 'summary');
    }

    public function testA404RemovesTheGameAtOnce(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $this->site->addGame([], $this->url('b'));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), Fixtures::status(404));
        $summary = $this->site->checker->run();
        $this->assertSame([$this->url('b')], $this->listed(), 'only the opted-out game is gone');
        $this->assertTrue($summary !== null && $summary->removed === 1 && $summary->updated === 1, 'summary');
        $this->assertContains('opted out', implode("\n", $summary->notes), 'said why');
    }

    public function testOtherFailuresMarkTheGameNotAnsweringAndKeepTheFirstTime(): void
    {
        $this->setUpSite();
        $failures = [
            'timeout' => new HttpResponse(0, '', '', HttpResponse::TIMEOUT),
            'servererror' => Fixtures::status(500),
            'redirect' => Fixtures::status(301),
            'broken' => new HttpResponse(200, 'application/json', '{nope'),
            'invalid' => Fixtures::ok(['format' => 1]),
            'forbidden' => Fixtures::status(403),
        ];
        foreach ($failures as $name => $answer) {
            $this->site->addGame([], $this->url($name));
            $this->site->transport->answer(Fixtures::fileUrl($this->url($name)), $answer);
        }
        $this->site->now += 3600;
        $first = $this->site->now;
        $summary = $this->site->checker->run();
        $this->assertTrue($summary !== null && $summary->notAnswering === 6 && $summary->removed === 0, 'all marked, none removed');
        $this->site->now += 3600;
        $this->site->checker->run();
        foreach (array_keys($failures) as $name) {
            $game = $this->site->store->find($this->url((string) $name));
            $this->assertTrue($game !== null && !$game->answering(), "{$name} is not answering");
            $this->assertSame($first, $game->firstFailedAt, "{$name}: the first failure is kept");
            $this->assertSame($this->site->now, $game->attemptedAt, "{$name}: attempted again");
            $this->assertSame($this->site->now - 7200, $game->checkedAt, "{$name}: the last good read is unchanged");
            $this->assertTrue($game->lastError !== null && $game->lastError !== '', "{$name}: there is a reason");
        }
    }

    public function testAGameFailingForThreeDaysIsRemoved(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), Fixtures::status(503));
        $start = $this->site->now + 100;
        $this->site->now = $start;
        $this->site->checker->run();
        $this->site->now = $start + 3 * self::DAY - 1;
        $this->site->checker->run();
        $this->assertSame([$this->url('a')], $this->listed(), 'one second short of 3 days: still listed');
        $this->site->now = $start + 3 * self::DAY;
        $summary = $this->site->checker->run();
        $this->assertSame([], $this->listed(), 'after 3 days of failures: removed');
        $this->assertTrue($summary !== null && $summary->removed === 1, 'counted as removed');
    }

    public function testAGameThatAnswersAgainIsAnsweringAndStartsANewCount(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $good = Fixtures::ok(Fixtures::listing([], $this->url('a')));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), Fixtures::status(500));
        $this->site->now += 2 * self::DAY;
        $this->site->checker->run();
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), $good);
        $this->site->now += self::DAY;
        $this->site->checker->run();
        $game = $this->site->store->find($this->url('a'));
        $this->assertTrue($game !== null && $game->answering() && $game->lastError === null, 'answering again');
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), Fixtures::status(500));
        $this->site->now += 2 * self::DAY;
        $this->site->checker->run();
        $this->assertSame([$this->url('a')], $this->listed(), 'two more days of failures do not add to the old ones');
    }

    public function testOneBadGameDoesNotStopTheOthers(): void
    {
        $this->setUpSite();
        foreach (['a', 'b', 'c'] as $name) {
            $this->site->addGame(['name' => "Game {$name}"], $this->url($name));
        }
        $this->site->transport->answer(Fixtures::fileUrl($this->url('b')), new HttpResponse(0, '', '', 'connection refused'));
        $this->site->now += 60;
        $summary = $this->site->checker->run();
        $this->assertTrue($summary !== null && $summary->checked === 3 && $summary->updated === 2 && $summary->notAnswering === 1, 'summary');
        $c = $this->site->store->find($this->url('c'));
        $this->assertSame($this->site->now, $c?->checkedAt, 'the game after the bad one was checked');
    }

    public function testAGameThatLeftWhileItWasBeingReadIsNotBroughtBack(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $listing = Fixtures::listing([], $this->url('a'));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), function () use ($listing): HttpResponse {
            $this->site->store->delete($this->url('a'));
            return Fixtures::ok($listing);
        });
        $summary = $this->site->checker->run();
        $this->assertSame([], $this->listed(), 'still gone');
        $this->assertTrue($summary !== null && $summary->updated === 0, 'nothing updated');
    }

    public function testTheBudgetLeavesTheRestForTheNextRunOldestFirst(): void
    {
        $this->setUpSite();
        // Five games, joined one after another, so their last reads are in this order: a, b, c, d, e (a the oldest).
        foreach (['a', 'b', 'c', 'd', 'e'] as $i => $name) {
            $this->site->now = 1_800_000_000 + $i * 10;
            $this->site->addGame([], $this->url($name));
            // Every read takes 10 seconds on the clock.
            $this->site->transport->answer(Fixtures::fileUrl($this->url($name)), function () use ($name): HttpResponse {
                $this->site->now += 10;
                return Fixtures::ok(Fixtures::listing([], $this->url($name)));
            });
        }
        $this->site->now = 1_800_001_000;
        $summary = $this->site->checker->run(25);
        $this->assertTrue($summary !== null, 'it ran');
        $this->assertSame(3, $summary->checked, 'reads at 0, 10 and 20 seconds; none after 25 are started');
        $this->assertSame(2, $summary->left, 'two left');
        $this->assertSame('checked 3, updated 3, marked not answering 0, removed 0, left for next run 2', $summary->line(), 'the line');
        $read = array_map(static fn($g) => $g->attemptedAt > 1_800_001_000, $this->site->store->oldestFirst());
        $this->assertSame([false, false, true, true, true], $read, 'the games not read are the ones that come first next time');
        $this->assertSame([$this->url('d'), $this->url('e')], array_slice(array_map(static fn($g) => $g->url, $this->site->store->oldestFirst()), 0, 2), 'd and e are the oldest now');

        $second = $this->site->checker->run(25);
        $this->assertTrue($second !== null && $second->checked === 3 && $second->left === 2, 'the next run reads three more');
        $order = array_map(static fn($g) => $g->url, $this->site->store->oldestFirst());
        $this->assertSame([$this->url('b'), $this->url('c'), $this->url('d'), $this->url('e'), $this->url('a')], $order, 'the second run read d and e first, then a; b and c wait');
    }

    public function testNoBudgetReadsEveryGame(): void
    {
        $this->setUpSite();
        foreach (['a', 'b', 'c'] as $name) {
            $this->site->addGame([], $this->url($name));
            $this->site->transport->answer(Fixtures::fileUrl($this->url($name)), function () use ($name): HttpResponse {
                $this->site->now += 3600;
                return Fixtures::ok(Fixtures::listing([], $this->url($name)));
            });
        }
        $summary = $this->site->checker->run();
        $this->assertTrue($summary !== null && $summary->checked === 3 && $summary->left === 0, 'all three, however long it takes');
        $zero = $this->site->checker->run(0);
        $this->assertTrue($zero !== null && $zero->checked === 0 && $zero->left === 3, 'a budget of zero starts nothing');
    }

    public function testAGameThatKeepsFailingDoesNotStarveTheOthers(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('bad'));
        $this->site->addGame([], $this->url('good'));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('bad')), Fixtures::status(500));
        $this->site->now += 100;
        $this->site->checker->run();
        $this->site->now += 100;
        $this->site->checker->run(0);
        $order = array_map(static fn($g) => $g->url, $this->site->store->oldestFirst());
        $this->assertSame([$this->url('bad'), $this->url('good')], $order, 'the failing game was read last time, so the other is not behind it');
    }

    public function testOnlyOneRunAtATime(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $other = new \GamesList\Data\GameStore($this->connection(), $this->tables());
        $this->assertTrue($other->lockChecks(), 'another run holds the lock');
        $this->assertSame(null, $this->site->checker->run(), 'this run does not start');
        $this->assertTrue(count($this->site->transport->calls) === 0, 'and reads nothing');
        $other->unlockChecks();
        $first = $this->site->checker->run();
        $second = $this->site->checker->run();
        $this->assertSame([true, true], [$first !== null, $second !== null], 'it can run once the other is done, and the lock is released after each run');
    }

    public function testTheLockIsReleasedWhenARunFails(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $this->site->transport->answer(Fixtures::fileUrl($this->url('a')), function (): HttpResponse {
            throw new RuntimeException('the transport broke');
        });
        $this->assertThrows(fn() => $this->site->checker->run(), RuntimeException::class, 'the transport broke');
        $other = new \GamesList\Data\GameStore($this->connection(), $this->tables());
        $this->assertTrue($other->lockChecks(), 'the lock was released');
        $other->unlockChecks();
    }

    public function testTheListingThatIsStoredIsTheValidatedOne(): void
    {
        $this->setUpSite();
        $this->site->addGame([], $this->url('a'));
        $this->site->serve(Fixtures::listing(['future' => 'x', 'updated_at' => '2026-12-18T00:00:00.5Z'], $this->url('a')));
        $this->site->checker->run();
        $game = $this->site->store->find($this->url('a'));
        $this->assertTrue($game !== null, 'listed');
        $this->assertSame(array_keys(Fixtures::listing([], $this->url('a'))), array_keys($game->listing), 'only the fields of the format are kept');
        $this->assertSame('2026-12-18T00:00:00Z', $game->listing['updated_at'], 'times are written back');
        $this->assertSame($game->listing, (new ListingValidator())->validate($game->listing, $this->url('a')), 'it passes the validator again');
    }
}
