<?php

declare(strict_types=1);

use GamesList\Http\Response;

/** The list pages a page at a time: the games on each page, the links between them, and the feed that stays whole. */
final class PagedPagesTest extends TestCase
{
    private TestSite $site;

    /**
     * A site with `$count` games, `Game 01` (the oldest) to `Game NN` (the newest), which the list shows newest first.
     * The odd ones are English RealmForge games of the `baronies` kind; the even ones are German bnt-enhanced games
     * with no game of their own.
     *
     * @param array<string, mixed> $settings
     */
    private function setUpSite(int $count, array $settings = []): void
    {
        $this->site = new TestSite($this->listDatabase(), $settings);
        for ($i = 1; $i <= $count; $i++) {
            $odd = $i % 2 === 1;
            $this->site->now += 60;
            $this->site->addGame([
                'name' => sprintf('Game %02d', $i), 'round' => null, 'language' => $odd ? 'en' : 'de',
                'engine' => $odd ? ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'] : ['key' => 'bnt-enhanced', 'name' => 'bnt-enhanced', 'version' => '2.4.0'],
                'game' => $odd ? ['key' => 'baronies', 'name' => 'Ashen Baronies'] : null,
            ], sprintf('https://game-%02d.example.org', $i));
        }
    }

    /**
     * @param list<string> $names
     * @param array<string, string> $query
     */
    private function assertPage(array $names, string $path, array $query, string $what): Response
    {
        $response = $this->site->get($path, $query);
        $this->assertSame(200, $response->status, $what . ': status');
        preg_match_all('/class="game-link"[^>]*>([^<]*)</', $response->body, $found);
        $this->assertSame($names, $found[1], $what);
        return $response;
    }

    public function testEachPageHoldsItsShareOfTheList(): void
    {
        $this->setUpSite(7, ['per_page' => 3]);
        $first = $this->assertPage(['Game 07', 'Game 06', 'Game 05'], '/', [], 'page 1');
        $this->assertContains('<p class="count">7 games</p>', $first->body, 'the count is the whole list');
        $this->assertContains('<p class="pager-summary">Games 1&ndash;3 of 7</p>', $first->body, 'the summary');
        $this->assertPage(['Game 04', 'Game 03', 'Game 02'], '/', ['page' => '2'], 'page 2');
        $last = $this->assertPage(['Game 01'], '/', ['page' => '3'], 'page 3');
        $this->assertContains('<p class="pager-summary">Game 7 of 7</p>', $last->body, 'the last page has one game');
        $this->assertContains('<span class="current" aria-current="page">3</span>', $last->body, 'it is marked');
        $this->assertPage(['Game 01'], '/', ['page' => '99'], 'past the end shows the last page');
        foreach (['abc', '0', '-1', '1.5', ''] as $bad) {
            $this->assertPage(['Game 07', 'Game 06', 'Game 05'], '/', ['page' => $bad], 'page=' . $bad . ' is page 1');
        }
    }

    public function testAVisitorCanChooseHowManyGamesAPageHolds(): void
    {
        $this->setUpSite(12, ['per_page' => 3]);
        $this->assertSame(10, count($this->names($this->site->get('/', ['per_page' => '10']))), 'ten a page');
        $this->assertSame(2, count($this->names($this->site->get('/', ['per_page' => '10', 'page' => '2']))), 'two on the second page');
        $all = $this->site->get('/', ['per_page' => '50']);
        $this->assertSame(12, count($this->names($all)), 'fifty holds them all');
        $this->assertNotContains('pager-pages', $all->body, 'one page needs no links');
        $this->assertContains('<form class="per-page"', $all->body, 'but the choice stays');
        foreach (['7', '0', '-10', '1000', 'all', '10.0', ''] as $bad) {
            $this->assertSame(3, count($this->names($this->site->get('/', ['per_page' => $bad]))), 'per_page=' . $bad . ' is the default of 3');
        }
    }

    public function testTheDefaultIs25WhenTheSettingIsMissingOrNotValid(): void
    {
        $this->setUpSite(26);
        $this->assertSame(25, count($this->names($this->site->get('/'))), 'no setting');
        $this->assertContains('Games 1&ndash;25 of 26', $this->site->get('/')->body, 'the summary');
        $this->assertSame(1, count($this->names($this->site->get('/', ['page' => '2']))), 'the 26th game is on page 2');
        foreach ([0, 501, -4, 'many', 2.5, true] as $bad) {
            $site = new TestSite($this->listDatabase(), ['per_page' => $bad]);
            for ($i = 1; $i <= 26; $i++) {
                $site->addGame(['name' => 'Game ' . $i], sprintf('https://game-%02d.example.org', $i));
            }
            $this->assertSame(25, count($this->names($site->get('/'))), 'per_page = ' . var_export($bad, true));
        }
    }

    public function testASettingThatIsNotAStandardSizeIsUsedAndOffered(): void
    {
        $this->setUpSite(7, ['per_page' => 4]);
        $first = $this->assertPage(['Game 07', 'Game 06', 'Game 05', 'Game 04'], '/', [], 'four a page');
        $this->assertContains('<option value="4" selected>4</option><option value="10">10</option>', $first->body, 'offered, and chosen');
        $this->assertPage(['Game 07', 'Game 06', 'Game 05', 'Game 04', 'Game 03', 'Game 02', 'Game 01'], '/', ['per_page' => '10'], 'a standard size still works');
        $this->assertPage(['Game 07', 'Game 06', 'Game 05', 'Game 04'], '/', ['per_page' => '5'], 'a size that is not offered is the setting');
    }

    public function testAShortListHasNoPagerAndALongerOneAtLeastTheSizeChoice(): void
    {
        $this->setUpSite(10);
        $this->assertNotContains('class="pager"', $this->site->get('/')->body, 'ten games: nothing under the table');
        $this->setUpSite(11);
        $body = $this->site->get('/')->body;
        $this->assertContains('<form class="per-page"', $body, 'eleven games: the choice');
        $this->assertNotContains('pager-pages', $body, 'but one page needs no links');
    }

    public function testLinksKeepTheFiltersAndThePageSizeAndStayInTheView(): void
    {
        $this->setUpSite(14, ['per_page' => 2]);
        $home = $this->assertPage(['Game 13', 'Game 11'], '/', ['language' => 'en'], 'english games');
        $this->assertContains('href="/?language=en&amp;page=2"', $home->body, 'a link keeps the filter');
        $this->assertContains('<input type="hidden" name="language" value="en">', $home->body, 'the size form keeps it too');
        $this->assertNotContains('name="page"', $home->body, 'and starts at page 1');
        $this->assertNotContains('per_page=', substr($home->body, (int) strpos($home->body, '<nav class="pager-pages"')), 'no size in the links when it is the default');

        $engine = $this->assertPage(['Game 13', 'Game 11'], '/realmforge', [], 'an engine view');
        $this->assertContains('href="/realmforge?page=2"', $engine->body, 'the view\'s own address, with no engine parameter');
        $this->assertNotContains('engine=', substr($engine->body, (int) strpos($engine->body, '<div class="pager">')), 'nothing the path already says');
        $this->assertContains('<form class="per-page" method="get" action="/realmforge">', $engine->body, 'the form stays in the view');

        $game = $this->assertPage(['Game 13', 'Game 11'], '/realmforge/baronies', ['language' => 'en', 'open' => '1'], 'a game view');
        $this->assertContains('href="/realmforge/baronies?language=en&amp;open=1&amp;page=2"', $game->body, 'filters in a game view');

        $byGame = $this->site->get('/realmforge', ['game' => 'baronies']);
        $this->assertContains('href="/realmforge?game=baronies&amp;page=2"', $byGame->body, 'a game chosen in an engine view is kept');

        $size = $this->assertPage(['Game 13', 'Game 11', 'Game 09', 'Game 07', 'Game 05', 'Game 03', 'Game 01'], '/', ['language' => 'en', 'per_page' => '10'], 'ten a page');
        $this->assertNotContains('pager-pages', $size->body, 'one page of seven');
        $filter = $this->assertPage(['Game 14', 'Game 13', 'Game 12', 'Game 11', 'Game 10', 'Game 09', 'Game 08', 'Game 07', 'Game 06', 'Game 05'], '/', ['per_page' => '10', 'page' => '1'], 'all, ten a page');
        $this->assertContains('<input type="hidden" name="per_page" value="10">', $filter->body, 'the filter form keeps the size');
        $this->assertContains('href="/?per_page=10&amp;page=2"', $filter->body, 'a link keeps the size');
        $this->assertContains('href="/?per_page=10" aria-label="Page 1"', $this->site->get('/', ['per_page' => '10', 'page' => '2'])->body, 'page 1 leaves the page out');
        $this->assertNotContains('name="per_page" value="2"', $home->body, 'the default is not carried');
        $this->assertNotContains('type="hidden" name="per_page"', $home->body, 'the default is left out of the filter form');
    }

    public function testAnEmptyResultShowsNoPager(): void
    {
        $this->setUpSite(7, ['per_page' => 3]);
        $body = $this->site->get('/', ['engine' => 'nope', 'page' => '3'])->body;
        $this->assertContains('No game matches', $body, 'the usual message');
        $this->assertContains('0 games', $body, 'the count');
        $this->assertNotContains('class="pager"', $body, 'no pager');
    }

    public function testTheFeedIsTheWholeListWhateverIsAskedFor(): void
    {
        $this->setUpSite(30);
        $whole = $this->site->get('/games.json');
        $this->assertSame(30, count($this->feedNames($whole)), 'every game');
        foreach ([['page' => '2'], ['per_page' => '10'], ['page' => '3', 'per_page' => '10'], ['page' => '99']] as $query) {
            $feed = $this->site->get('/games.json', $query);
            $this->assertSame($whole->body, $feed->body, 'the same feed with ' . json_encode($query));
        }
        $this->assertSame(15, count($this->feedNames($this->site->get('/games.json', ['language' => 'en', 'per_page' => '10']))), 'filters still apply');
    }

    /** @return list<string> */
    private function names(Response $response): array
    {
        preg_match_all('/class="game-link"[^>]*>([^<]*)</', $response->body, $found);
        return $found[1];
    }

    /** @return list<mixed> */
    private function feedNames(Response $response): array
    {
        $data = json_decode($response->body, true, 16, JSON_THROW_ON_ERROR);
        $games = is_array($data) && is_array($data['games'] ?? null) ? $data['games'] : [];
        return array_values(array_map(static fn(mixed $game): mixed => is_array($game) ? ($game['name'] ?? null) : null, $games));
    }
}
