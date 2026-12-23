<?php

declare(strict_types=1);

use GamesList\Data\Filter;
use GamesList\Data\GameStore;
use GamesList\Listing\ListingValidator;

final class GameStoreTest extends TestCase
{
    private GameStore $store;

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function save(string $url, array $changes = [], int $now = 1000): array
    {
        $listing = Fixtures::listing(['icon' => null] + $changes, $url);
        $clean = (new ListingValidator())->validate($listing, $url);
        $this->store->save($clean, $now);
        return $clean;
    }

    private function setUpStore(): void
    {
        $this->store = new GameStore($this->listDatabase());
    }

    /** @return list<string> */
    private function urls(Filter $filter): array
    {
        return array_map(static fn($g) => $g->url, $this->store->search($filter));
    }

    public function testAGameIsSavedAndReadBack(): void
    {
        $this->setUpStore();
        $saved = $this->save('https://a.example.org', ['name' => "Drache \u{1F409} & <Co>"], 5000);
        $game = $this->store->find('https://a.example.org');
        $this->assertTrue($game !== null, 'found');
        $this->assertSame($saved, $game->listing, 'the listing, with emoji, comes back whole');
        $this->assertSame([5000, 5000, 5000, null, null], [$game->joinedAt, $game->checkedAt, $game->attemptedAt, $game->firstFailedAt, $game->lastError], 'times');
        $this->assertTrue($game->answering(), 'answering');
        $this->assertSame(null, $this->store->find('https://nope.example.org'), 'not listed');
        $this->assertSame(1, $this->store->count(), 'count');
    }

    public function testSavingAgainReplacesTheEntryAndKeepsWhenItJoined(): void
    {
        $this->setUpStore();
        $this->save('https://a.example.org', ['name' => 'Old'], 1000);
        $this->store->markFailure('https://a.example.org', 'down', 1500);
        $this->save('https://a.example.org', ['name' => 'New', 'players' => 7, 'active_players' => 2, 'signup_open' => false], 2000);
        $game = $this->store->find('https://a.example.org');
        $this->assertTrue($game !== null, 'found');
        $this->assertSame('New', $game->listing['name'], 'the new listing');
        $this->assertSame([1000, 2000, 2000, null, null], [$game->joinedAt, $game->checkedAt, $game->attemptedAt, $game->firstFailedAt, $game->lastError], 'joined kept, failure cleared');
        $this->assertSame(1, $this->store->count(), 'still one game');
        $this->assertSame([], $this->urls(new Filter(open: true)), 'the open flag was updated');
    }

    public function testAddressesAreCaseSensitive(): void
    {
        $this->setUpStore();
        $this->save('https://example.org/Game');
        $this->save('https://example.org/game');
        $this->assertSame(2, $this->store->count(), 'two games');
        $this->assertSame(true, $this->store->delete('https://example.org/Game'), 'deleted one');
        $this->assertSame(false, $this->store->delete('https://example.org/Game'), 'and it is gone');
        $this->assertSame(1, $this->store->count(), 'one left');
    }

    public function testAFailureKeepsItsFirstTime(): void
    {
        $this->setUpStore();
        $this->save('https://a.example.org', [], 1000);
        $this->store->markFailure('https://a.example.org', 'first', 2000);
        $this->store->markFailure('https://a.example.org', str_repeat('long ', 100), 3000);
        $game = $this->store->find('https://a.example.org');
        $this->assertTrue($game !== null, 'found');
        $this->assertSame(2000, $game->firstFailedAt, 'the first failure of the run');
        $this->assertSame(3000, $game->attemptedAt, 'the last attempt');
        $this->assertSame(1000, $game->checkedAt, 'the last good read is unchanged');
        $this->assertSame(255, strlen((string) $game->lastError), 'the reason is cut to fit');
        $this->assertTrue(!$game->answering(), 'not answering');
    }

    public function testSearchFiltersAndOrder(): void
    {
        $this->setUpStore();
        $round = static fn(string $start): array => ['round' => ['starts_at' => $start, 'ends_at' => null]];
        $this->save('https://old.example.org', $round('2026-01-01T00:00:00Z') + ['language' => 'en-GB'], 100);
        $this->save('https://new.example.org', $round('2026-12-01T00:00:00Z') + ['language' => 'de-AT', 'signup_open' => false], 100);
        $this->save('https://mid.example.org', $round('2026-06-01T00:00:00Z') + ['game' => ['key' => 'sovereign', 'name' => 'Sovereign']], 100);
        $this->save('https://bnt.example.org', ['round' => null, 'game' => null, 'engine' => ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.0.0']], 1_790_000_000);
        $this->save('https://bnt-old.example.org', ['round' => null, 'game' => null, 'engine' => ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.0.0']], 1_000);

        $this->assertSame(['https://new.example.org', 'https://bnt.example.org', 'https://mid.example.org', 'https://old.example.org', 'https://bnt-old.example.org'],
            $this->urls(new Filter()), 'newest round first; a game with no round counts from when it joined');
        $this->assertSame(['https://bnt.example.org', 'https://bnt-old.example.org'], $this->urls(new Filter(engine: 'bnt-enhanced')), 'engine');
        $this->assertSame(['https://mid.example.org'], $this->urls(new Filter(game: 'sovereign')), 'game');
        $this->assertSame(['https://mid.example.org'], $this->urls(new Filter(engine: 'realmforge', game: 'sovereign')), 'engine and game');
        $this->assertSame([], $this->urls(new Filter(engine: 'bnt-enhanced', game: 'sovereign')), 'engine and game that do not go together');
        $this->assertSame(['https://new.example.org'], $this->urls(new Filter(language: 'de')), 'the first part of the language');
        $this->assertSame(['https://old.example.org'], $this->urls(new Filter(language: 'en', engine: 'realmforge', game: 'baronies', open: true)), 'all four');
        $this->assertTrue(!in_array('https://new.example.org', $this->urls(new Filter(open: true)), true), 'closed sign-up is left out');
        $this->assertSame(4, count($this->urls(new Filter(open: true))), 'open sign-up');
    }

    public function testCountAndPageFollowTheSameFiltersAndOrderAsSearch(): void
    {
        $this->setUpStore();
        // Seven games that joined an hour apart (none has a round), the newest first: g7 ... g1. Even numbers are German.
        for ($i = 1; $i <= 7; $i++) {
            $this->save("https://g{$i}.example.org", ['round' => null, 'language' => $i % 2 === 0 ? 'de' : 'en', 'signup_open' => $i !== 5], 1000 + $i * 3600);
        }
        $all = $this->urls(new Filter());
        $this->assertSame(['g7', 'g6', 'g5', 'g4', 'g3', 'g2', 'g1'], array_map(static fn(string $u): string => explode('.', substr($u, 8))[0], $all), 'the order');
        $this->assertSame(7, $this->store->countMatching(new Filter()), 'every game');
        $this->assertSame(3, $this->store->countMatching(new Filter(language: 'de')), 'a filter');
        $this->assertSame(3, $this->store->countMatching(new Filter(language: 'en', open: true)), 'two filters (g5 is English but closed)');
        $this->assertSame(0, $this->store->countMatching(new Filter(engine: 'nope')), 'nothing matches');

        $page = fn(Filter $filter, int $limit, int $offset): array => array_map(static fn($g) => $g->url, $this->store->searchPage($filter, $limit, $offset));
        $this->assertSame(array_slice($all, 0, 3), $page(new Filter(), 3, 0), 'the first page');
        $this->assertSame(array_slice($all, 3, 3), $page(new Filter(), 3, 3), 'the second page');
        $this->assertSame(array_slice($all, 6, 3), $page(new Filter(), 3, 6), 'a short last page');
        $this->assertSame([], $page(new Filter(), 3, 9), 'past the end');
        $this->assertSame($all, $page(new Filter(), 100, 0), 'a page bigger than the list');
        $de = $this->urls(new Filter(language: 'de'));
        $this->assertSame(array_slice($de, 1, 2), $page(new Filter(language: 'de'), 2, 1), 'a page of a filtered list');
        $this->assertSame([], $page(new Filter(), 0, 0), 'a limit of nothing');
    }

    public function testFacetsListWhatTheFiltersCanChooseFrom(): void
    {
        $this->setUpStore();
        $this->save('https://a.example.org', ['language' => 'de-AT']);
        $this->save('https://b.example.org', ['game' => ['key' => 'sovereign', 'name' => 'Sovereign Stars'], 'language' => 'en']);
        $this->save('https://c.example.org', ['game' => null, 'engine' => ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.0.0'], 'language' => 'en']);
        $facets = $this->store->facets();
        $this->assertSame(['bnt-enhanced' => 'bnt-enhanced', 'realmforge' => 'RealmForge'], $facets['engines'], 'engines');
        $this->assertSame([
            ['engine' => 'realmforge', 'key' => 'baronies', 'name' => 'Ashen Baronies'],
            ['engine' => 'realmforge', 'key' => 'sovereign', 'name' => 'Sovereign Stars'],
        ], $facets['games'], 'games (none for a game without a game)');
        $this->assertSame(['de', 'en'], $facets['languages'], 'languages');
    }

    public function testTheOldestReadComesFirst(): void
    {
        $this->setUpStore();
        $this->save('https://a.example.org', [], 3000);
        $this->save('https://b.example.org', [], 1000);
        $this->save('https://c.example.org', [], 2000);
        $this->store->markFailure('https://b.example.org', 'down', 4000);
        $this->assertSame(['https://c.example.org', 'https://a.example.org', 'https://b.example.org'],
            array_map(static fn($g) => $g->url, $this->store->oldestFirst()), 'a failed read counts as a read');
    }

    public function testATransactionRollsBackOnAnError(): void
    {
        $this->setUpStore();
        $this->save('https://a.example.org');
        $this->assertThrows(function (): void {
            $this->store->transaction(function (): void {
                $this->store->delete('https://a.example.org');
                throw new RuntimeException('boom');
            });
        }, RuntimeException::class, 'boom', 'the error goes on');
        $this->assertSame(1, $this->store->count(), 'the delete was undone');
        $this->assertSame(7, $this->store->transaction(fn(): int => 7), 'a transaction returns its result');
    }

    public function testOnlyOneRunHoldsTheCheckLock(): void
    {
        $this->setUpStore();
        $other = new GameStore($this->connection());
        $this->assertSame(true, $this->store->lockChecks(), 'the first run gets the lock');
        $this->assertSame(false, $other->lockChecks(), 'a second run does not');
        $this->store->unlockChecks();
        $this->assertSame(true, $other->lockChecks(), 'it is free again once released');
        $other->unlockChecks();
    }
}
