<?php

declare(strict_types=1);

use GamesList\Http\Response;

final class PagesTest extends TestCase
{
    private TestSite $site;

    private function setUpSite(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $realm = ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'];
        $this->site->addGame([
            'name' => 'Alpha Baronies', 'description' => "Line one\nLine two", 'engine' => $realm, 'language' => 'en',
            'round' => ['name' => 'Round 1', 'starts_at' => '2026-12-29T17:09:00Z', 'ends_at' => '2027-01-28T17:09:00Z'],
        ], 'https://alpha.example.org');
        $this->site->addGame([
            'name' => 'Beta Stars', 'engine' => $realm, 'language' => 'de-AT', 'signup_open' => false, 'players' => null, 'active_players' => null,
            'game' => ['key' => 'sovereign', 'name' => 'Sovereign Stars', 'family' => 'empire'],
            'round' => ['starts_at' => '2026-06-01T00:00:00Z', 'ends_at' => null], 'extra' => ['Resets' => 'Monthly', 'Turns' => '24'],
        ], 'https://beta.example.org');
        $this->site->now -= 100 * 86400;   // Gamma has no round: it sorts by when it joined (2026-10-07)
        $this->site->addGame([
            'name' => 'Gamma Traders', 'engine' => ['key' => 'bnt', 'name' => 'bnt-enhanced', 'version' => '2.4.0'], 'game' => null,
            'round' => null, 'language' => 'en', 'extra' => null,
        ], 'https://gamma.example.org');
        $this->site->now += 100 * 86400;
        $this->site->addGame([
            'name' => 'Delta Shires', 'engine' => $realm, 'game' => ['key' => 'shires', 'name' => 'Shires of Arcady'], 'language' => 'fr',
            'round' => ['starts_at' => '2026-11-01T00:00:00Z', 'ends_at' => null],
        ], 'https://delta.example.org');
        $this->site->store->markFailure('https://delta.example.org', 'The game did not answer within 10 seconds.', $this->site->now - 3600);
    }

    /** @param list<string> $names */
    private function assertNames(Response $response, array $names, string $what): void
    {
        preg_match_all('/class="game-link"[^>]*>([^<]*)</', $response->body, $found);
        $this->assertSame($names, $found[1], $what);
    }

    public function testTheHomePageListsEveryGameNewestRoundFirst(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/');
        $this->assertSame(200, $response->status, 'status');
        $this->assertNames($response, ['Alpha Baronies', 'Delta Shires', 'Gamma Traders', 'Beta Stars'], 'newest round first (a game with no round counts from when it joined)');
    }

    public function testAGameShowsItsFacts(): void
    {
        $this->setUpSite();
        $body = $this->site->get('/')->body;
        $this->assertContains('<a class="game-link" href="https://alpha.example.org" rel="noopener nofollow ugc">Alpha Baronies</a>', $body, 'name linked to its url');
        $this->assertContains('Line one' . "\n" . 'Line two', $body, 'description with its line break');
        $this->assertContains('<a class="engine" href="/realmforge">RealmForge</a> <a class="variant" href="/realmforge/baronies">Ashen Baronies</a> <small class="version">0.5.0</small>', $body, 'engine and game');
        $this->assertContains('<span class="pill pill-open">Open</span>', $body, 'sign-up open');
        $this->assertContains('<span class="pill pill-closed">Closed</span>', $body, 'sign-up closed');
        $this->assertContains('<td class="col-players">42 (17 active)</td>', $body, 'players');
        $this->assertContains('<td class="col-language">de-AT</td>', $body, 'language');
        $this->assertContains('<span class="hidden-counts">hidden</span>', $body, 'hidden counts');
        $this->assertContains('<span class="round-name">Round 1</span>', $body, 'round name');
        $this->assertContains('<span class="round-starts">starts <time datetime="2026-12-29T17:09:00Z"><span class="nowrap">2026-12-29</span> <span class="nowrap">17:09&nbsp;UTC</span></time></span>', $body, 'round start on its own line');
        $this->assertContains('<span class="round-ends">ends <time datetime="2027-01-28T17:09:00Z">', $body, 'round end on its own line');
        $this->assertContains('<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $this->site->now) . '">', $body, 'last checked');
        $this->assertContains('<dl class="extra"><div><dt>Resets</dt> <dd>Monthly</dd></div><div><dt>Turns</dt> <dd>24</dd></div></dl>', $body, 'extra facts');
        $this->assertContains('<span class="badge">Not answering since ', $body, 'not answering');
        $this->assertContains('<tr class="not-answering">', $body, 'its row is marked');
        $this->assertSame(5, substr_count($body, '<tr'), 'a header row and a row for each game, in one table');
        $this->assertContains('<table class="games"><thead><tr><th scope="col" class="col-name">Game</th>', $body, 'a header row with the look\'s labels');
        $this->assertContains('<p class="description">Line one' . "\n" . 'Line two</p>', $body, 'the description sits under the name, in the name column');
        $this->assertContains('<h1>Complete Games List</h1>', $body, 'the home page heading');
        $this->assertContains('<title>Complete Games List - Dragonsys Games</title>', $body, 'the home page title');
        $this->assertNotContains('<ol', $body, 'no list');
        $this->assertContains('4 games', $body, 'count');
        $this->assertContains('href="/join"', $body, 'a link for game admins');
        $this->assertNotContains('<script', $body, 'no script');
        $this->assertNotContains('style="', $body, 'no inline style');
        $this->assertNotContains('onclick', $body, 'no handlers');
    }

    public function testTheMenuLinksTheWiki(): void
    {
        $this->site = new TestSite($this->listDatabase());
        foreach (['/', '/join', '/privacy'] as $path) {
            $this->assertContains('<a href="/leave">Remove a game</a> <a href="/wiki/">Wiki</a> <a href="/games.json">JSON feed</a></nav>', $this->site->get($path)->body, 'the menu on ' . $path . ' links the wiki before the feed');
        }
    }

    public function testTheFooterHasOneLinePerPartAndThisYearsCopyright(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $body = $this->site->get('/')->body;
        $this->assertContains('stores only what the listing gives.</p><p class="copyright">', $body, 'the first sentence ends its own line, then the copyright');
        $this->assertContains('<p class="copyright">&copy; ' . gmdate('Y') . ' <a href="https://dragonsys.org">Dragonsys.org</a>. Version ' . \GamesList\Version::VALUE . '. <a href="https://github.com/Dragonsys/games-list">Source</a>. <a href="/privacy">Privacy policy</a>.</p>', $body, 'the copyright has the current year, a link, then the version, the source and the privacy policy');
        $this->assertNotContains('It sets no cookie', $body, 'the cookie line is gone');
    }

    public function testThePrivacyPageSaysWhatIsKeptAndSetsNoCookie(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $response = $this->site->get('/privacy');
        $this->assertSame(200, $response->status, 'the page');
        $this->assertContains('<h1>Privacy policy</h1>', $response->body, 'its heading');
        $this->assertContains('<code>gl_csrf</code>', $response->body, 'the one cookie');
        $this->assertContains('windows of 10 minutes', $response->body, 'the rate-limit window, from the configuration');
        $this->assertContains('after 3 days of failed reads', $response->body, 'the removal, from the configuration');
        $this->assertContains('<h2>The wiki</h2>', $response->body, 'a section on the wiki');
        $this->assertContains('there is no public sign-up, and the wiki sends no email', $response->body, 'who has accounts');
        $this->assertContains('keep me logged in', $response->body, 'the wiki\'s sign-in cookies');
        $this->assertContains('for about 90 days', $response->body, 'how long the wiki keeps edit addresses');
        $this->assertSame([], $response->cookies, 'no cookie');
        $this->assertSame(404, $this->site->get('/privacy/more')->status, 'nothing below it');
    }

    public function testTheHomeHeadingAndIntroComeFromTheSettings(): void
    {
        $default = (new TestSite($this->listDatabase()))->get('/')->body;
        $this->assertContains('<p class="intro">Running games built on the Dragonsys engines. Each entry is read from the game&apos;s own listing about once an hour.</p>', $default, 'the default intro');
        $this->assertContains('<h1>Complete Games List</h1>', $default, 'the default heading');

        $this->site = new TestSite($this->listDatabase(), ['home' => ['title' => 'All <Our> Games', 'intro' => 'Every game we know of & love.']]);
        $body = $this->site->get('/')->body;
        $this->assertContains('<h1>All &lt;Our&gt; Games</h1>', $body, 'the configured heading, escaped');
        $this->assertContains('<title>All &lt;Our&gt; Games - Dragonsys Games</title>', $body, 'the configured page title');
        $this->assertContains('<p class="intro">Every game we know of &amp; love.</p>', $body, 'the configured intro, escaped');
        $this->assertNotContains('Complete Games List', $body, 'nothing of the old heading');
        $this->assertNotContains('Each entry is read', $body, 'nothing of the old intro');
        $this->assertContains('<h1>All &lt;Our&gt; Games</h1>', $this->site->get('/', ['language' => 'en'])->body, 'a filtered home page too');
    }

    public function testABadHomeSettingFallsBackToTheDefaultText(): void
    {
        foreach (['', '  ', 5, ['x'], str_repeat('t', 501)] as $bad) {
            $site = new TestSite($this->listDatabase(), ['home' => ['title' => $bad, 'intro' => $bad]]);
            $body = $site->get('/')->body;
            $this->assertContains('<h1>Complete Games List</h1>', $body, 'heading for ' . var_export($bad, true));
            $this->assertContains('Each entry is read from the game', $body, 'intro for ' . var_export($bad, true));
        }
    }

    public function testTheHomeIntroCanBeSwitchedOff(): void
    {
        $this->site = new TestSite($this->listDatabase(), ['home' => ['intro' => 'Every game we know of.', 'show_intro' => false]]);
        $body = $this->site->get('/')->body;
        $this->assertNotContains('<p class="intro">', $body, 'no introduction');
        $this->assertNotContains('Every game we know of.', $body, 'not even its text');
        $this->assertContains('<h1>Complete Games List</h1>', $body, 'the heading stays');
        $this->assertNotContains('<p class="intro">', $this->site->get('/', ['language' => 'en'])->body, 'a filtered page too');

        $this->site = new TestSite($this->listDatabase(), ['home' => ['show_intro' => true]]);
        $this->assertContains('<p class="intro">Running games built', $this->site->get('/')->body, 'true shows the default');
    }

    public function testOnlyARealFalseSwitchesTheHomeIntroOff(): void
    {
        foreach ([0, '', 'false', 'no', null, [], ['x']] as $notABool) {
            $site = new TestSite($this->listDatabase(), ['home' => ['show_intro' => $notABool]]);
            $this->assertContains('<p class="intro">Running games built', $site->get('/')->body, 'intro shown for ' . var_export($notABool, true));
        }
    }

    public function testTheHomeHeadingCanBeHiddenWithoutLosingItsSpace(): void
    {
        $this->site = new TestSite($this->listDatabase(), ['home' => ['title' => 'All Our Games', 'show_title' => false]]);
        $body = $this->site->get('/')->body;
        $this->assertContains('<h1 class="heading-hidden">All Our Games</h1>', $body, 'the heading stays in the page, marked hidden');
        $this->assertContains('<title>All Our Games - Dragonsys Games</title>', $body, 'the browser title is unchanged');
        $this->assertContains('<p class="intro">Running games built', $body, 'the introduction is a switch of its own');
        $this->assertContains('<h1 class="heading-hidden">All Our Games</h1>', $this->site->get('/', ['language' => 'en'])->body, 'a filtered page too');

        $this->site = new TestSite($this->listDatabase(), ['home' => ['show_title' => true]]);
        $this->assertContains('<h1>Complete Games List</h1>', $this->site->get('/')->body, 'true shows the heading');
    }

    public function testOnlyARealFalseHidesTheHomeHeading(): void
    {
        foreach ([0, 'false', null, ['x']] as $notABool) {
            $site = new TestSite($this->listDatabase(), ['home' => ['show_title' => $notABool]]);
            $body = $site->get('/')->body;
            $this->assertContains('<h1>Complete Games List</h1>', $body, 'heading shown for ' . var_export($notABool, true));
            $this->assertNotContains('heading-hidden', $body, 'nothing hidden for ' . var_export($notABool, true));
        }
    }

    public function testEngineAndGamePagesIgnoreTheHomeTitleSwitch(): void
    {
        $looks = $this->tempTree(['realmforge/look.json' => '{"title":"Realms"}']);
        $this->site = new TestSite($this->listDatabase(), ['home' => ['show_title' => false]], looksRoot: $looks);
        $this->site->addGame(['name' => 'Alpha Baronies', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0']], 'https://alpha.example.org');
        $this->assertContains('class="heading-hidden"', $this->site->get('/')->body, 'the home page hides it');
        foreach (['/realmforge', '/realmforge/baronies'] as $path) {
            $body = $this->site->get($path)->body;
            $this->assertNotContains('heading-hidden', $body, $path . ' keeps its heading');
            $this->assertContains('<h1>', $body, $path . ' still has one');
        }
    }

    public function testAHiddenHomeHeadingStillNamesTheListOnThePrivacyPage(): void
    {
        $this->site = new TestSite($this->listDatabase(), ['home' => ['title' => 'All Our Games', 'show_title' => false]]);
        $this->assertContains('This page covers the list at games.dragonsys.org, All Our Games: what it collects', $this->site->get('/privacy')->body, 'the configured name');
    }

    public function testAnEmptyHomeIntroIsTheDefaultNotNothing(): void
    {
        foreach (['', '   ', "\n"] as $empty) {
            $site = new TestSite($this->listDatabase(), ['home' => ['intro' => $empty]]);
            $this->assertContains('<p class="intro">Running games built', $site->get('/')->body, 'default for ' . var_export($empty, true));
        }
    }

    public function testEnginePagesKeepTheirLooksIntroWhateverTheSwitchSays(): void
    {
        $looks = $this->tempTree(['realmforge/look.json' => '{"intro":"Browser empire games."}']);
        $this->site = new TestSite($this->listDatabase(), ['home' => ['show_intro' => false]], looksRoot: $looks);
        $this->site->addGame();
        $this->assertContains('<p class="intro">Browser empire games.</p>', $this->site->get('/realmforge')->body, 'the engine page');
        $this->assertContains('<p class="intro">Browser empire games.</p>', $this->site->get('/realmforge/baronies')->body, 'the game page');
        $this->assertNotContains('<p class="intro">', $this->site->get('/')->body, 'while the home page has none');
    }

    public function testEngineAndGamePagesIgnoreTheHomeSettings(): void
    {
        $this->site = new TestSite($this->listDatabase(), ['home' => ['title' => 'All Our Games', 'intro' => 'Every game we know of.']]);
        $this->site->addGame(['name' => 'Alpha Baronies', 'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0']], 'https://alpha.example.org');
        foreach (['/realmforge', '/realmforge/baronies'] as $path) {
            $body = $this->site->get($path)->body;
            $this->assertNotContains('All Our Games', $body, $path . ' keeps its own heading');
            $this->assertNotContains('Every game we know of.', $body, $path . ' keeps its own intro');
        }
    }

    public function testThePrivacyPageNamesTheListByItsConfiguredHeading(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $this->assertContains('This page covers the list at games.dragonsys.org, Complete Games List: what it collects', $this->site->get('/privacy')->body, 'the default name');
        $this->site = new TestSite($this->listDatabase(), ['home' => ['title' => 'All Our <Games>']]);
        $body = $this->site->get('/privacy')->body;
        $this->assertContains('This page covers the list at games.dragonsys.org, All Our &lt;Games&gt;: what it collects', $body, 'the configured name, escaped');
        $this->assertNotContains('Complete Games List', $body, 'nothing of the old name');
    }

    public function testAnEmptyListSaysSo(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $body = $this->site->get('/')->body;
        $this->assertContains('0 games', $body, 'count');
        $this->assertContains('No game matches', $body, 'a message');
        $this->assertContains('add a game', $body, 'and how to add one');
    }

    public function testTheListFiltersByEngineGameLanguageAndOpenSignup(): void
    {
        $this->setUpSite();
        $this->assertNames($this->site->get('/', ['engine' => 'bnt']), ['Gamma Traders'], 'engine');
        $this->assertNames($this->site->get('/', ['game' => 'sovereign']), ['Beta Stars'], 'game');
        $this->assertNames($this->site->get('/', ['engine' => 'realmforge', 'game' => 'sovereign']), ['Beta Stars'], 'engine and game');
        $this->assertNames($this->site->get('/', ['engine' => 'bnt', 'game' => 'sovereign']), [], 'a game of another engine');
        $this->assertNames($this->site->get('/', ['language' => 'de']), ['Beta Stars'], 'language by its first part');
        $this->assertNames($this->site->get('/', ['language' => 'DE-at']), ['Beta Stars'], 'any case, any region');
        $this->assertNames($this->site->get('/', ['language' => 'en']), ['Alpha Baronies', 'Gamma Traders'], 'english');
        $this->assertNames($this->site->get('/', ['open' => '1']), ['Alpha Baronies', 'Delta Shires', 'Gamma Traders'], 'open sign-up');
        $this->assertNames($this->site->get('/', ['open' => '1', 'language' => 'en', 'engine' => 'realmforge']), ['Alpha Baronies'], 'three filters');
        $this->assertNames($this->site->get('/', ['engine' => 'nope']), [], 'an engine that has no games');
        $this->assertContains('Try fewer filters', $this->site->get('/', ['engine' => 'nope'])->body, 'a hint');
    }

    public function testBadFilterValuesAreIgnored(): void
    {
        $this->setUpSite();
        $all = ['Alpha Baronies', 'Delta Shires', 'Gamma Traders', 'Beta Stars'];
        foreach ([['engine' => "x' OR 1=1 --"], ['engine' => 'RealmForge'], ['game' => '../x'], ['language' => '%%'], ['language' => '123'], ['open' => 'maybe'], ['open' => '0'], ['engine' => ''], ['unknown' => 'x']] as $query) {
            $this->assertNames($this->site->get('/', $query), $all, json_encode($query) ?: 'query');
        }
        $this->assertNames($this->site->get('/', ['engine' => ['a', 'b']]), $all, 'an array');
    }

    public function testTheFilterFormKeepsItsChoicesAndWorksWithoutScript(): void
    {
        $this->setUpSite();
        $body = $this->site->get('/', ['engine' => 'realmforge', 'language' => 'de', 'open' => '1'])->body;
        $this->assertContains('<form class="filters" method="get" action="/">', $body, 'a plain GET form');
        $this->assertContains('<option value="realmforge" selected>RealmForge</option>', $body, 'the engine is chosen');
        $this->assertContains('<option value="de" selected>de</option>', $body, 'the language is chosen');
        $this->assertContains('name="open" value="1" checked', $body, 'open sign-up is ticked');
        $this->assertContains('<option value="sovereign">Sovereign Stars</option>', $body, 'games of the chosen engine');
        $this->assertContains('<option value="sovereign">Sovereign Stars (RealmForge)</option>', $this->site->get('/')->body, 'with no engine chosen, games name their engine');
        $this->assertContains('<button type="submit">Filter</button>', $body, 'a button');
        $this->assertNotContains('<script', $body, 'no script');
    }

    public function testAnEngineView(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/realmforge');
        $this->assertSame(200, $response->status, 'status');
        $this->assertNames($response, ['Alpha Baronies', 'Delta Shires', 'Beta Stars'], 'only its games');
        $this->assertContains('<title>RealmForge games - Dragonsys Games</title>', $response->body, 'its look gives the title');
        $this->assertContains('href="/look/realmforge/style.css?v=', $response->body, 'its look gives the stylesheet');
        $this->assertContains('<th scope="col" class="col-players">Empires</th>', $response->body, 'its look labels the players');
        $this->assertContains('<form class="filters" method="get" action="/realmforge">', $response->body, 'the form stays in the view');
        $this->assertNotContains('name="engine"', $response->body, 'no engine choice inside an engine');
        $this->assertNames($this->site->get('/realmforge', ['engine' => 'bnt']), ['Alpha Baronies', 'Delta Shires', 'Beta Stars'], 'the view wins over a query');
        $this->assertNames($this->site->get('/realmforge', ['language' => 'fr']), ['Delta Shires'], 'filters work inside a view');
        $this->assertNames($this->site->get('/realmforge/'), ['Alpha Baronies', 'Delta Shires', 'Beta Stars'], 'a closing slash');
        $bnt = $this->site->get('/bnt');
        $this->assertNames($bnt, ['Gamma Traders'], 'another engine');
        $this->assertContains('<title>bnt-enhanced games - Dragonsys Games</title>', $bnt->body, 'its own look');
        $this->assertContains('<th scope="col" class="col-players">Pilots</th>', $bnt->body, 'its own labels');
    }

    public function testAGameView(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/realmforge/sovereign');
        $this->assertSame(200, $response->status, 'status');
        $this->assertNames($response, ['Beta Stars'], 'only that game');
        $this->assertContains('<title>RealmForge games - Dragonsys Games</title>', $response->body, 'a game with no look of its own is titled by its engine\'s look');
        $this->assertNotContains('/look/realmforge/sovereign/', $response->body, 'no look folder of its own');
        $this->assertContains('href="/look/realmforge/style.css?v=', $response->body, 'falls back to the engine\'s look');
        $this->assertNotContains('name="game"', $response->body, 'no game choice inside a game');
        $this->assertSame(404, $this->site->get('/bnt/sovereign')->status, 'a game of another engine');
    }

    public function testViewsOfThingsThatDoNotExistAre404(): void
    {
        $this->setUpSite();
        foreach (['/nothing', '/realmforge/unknown', '/realmforge/baronies/extra', '/Realmforge', '/real_forge', '/realmforge//baronies',
            '/join/x', '/leave/x', '/games.json/x', '/assets', '/look', '/look/realmforge', '/cron', '/cron/other', '/src', '/config', '/.env', '/realmforge/..',
            '/games', '/index.php'] as $path) {
            $response = $this->site->get($path);
            $this->assertSame(404, $response->status, "{$path} is not found");
            $this->assertContains('Not found', $response->body, "{$path} says so");
        }
    }

    public function testAnEngineWithALookIsThereEvenWithNoGames(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $response = $this->site->get('/realmforge');
        $this->assertSame(200, $response->status, 'RealmForge has a look, so its view exists');
        $this->assertContains('0 games', $response->body, 'and is empty');
        $this->assertSame(404, $this->site->get('/some-engine')->status, 'an engine with neither games nor a look');
    }

    public function testOtherMethodsAreRefused(): void
    {
        $this->setUpSite();
        foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $method) {
            foreach (['/', '/realmforge', '/games.json', '/look/realmforge/style.css', '/leave'] as $path) {
                $response = $this->site->request($method, $path);
                $this->assertSame(405, $response->status, "{$method} {$path}");
                $this->assertContains('GET', (string) $response->header('Allow'), "{$method} {$path} says what is allowed");
            }
        }
        $this->assertSame(200, $this->site->request('HEAD', '/')->status, 'HEAD works');
    }

    public function testTheFeedIsTheStoredListingsPlusCheckedAtAndAnswering(): void
    {
        $this->setUpSite();
        $response = $this->site->get('/games.json');
        $this->assertSame(200, $response->status, 'status');
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'), 'type');
        $this->assertSame('*', $response->header('Access-Control-Allow-Origin'), 'anyone may read it');
        $this->assertSame([], $response->cookies, 'no cookie');
        $games = $this->feedGames($response);
        $names = array_map(static fn(array $game): mixed => $game['name'], $games);
        $this->assertSame(['Alpha Baronies', 'Delta Shires', 'Gamma Traders', 'Beta Stars'], $names, 'the same order as the page');
        $alpha = $games[0];
        $this->assertSame(true, $alpha['answering'], 'answering');
        $this->assertSame('2027-01-15T08:00:00Z', $alpha['checked_at'], 'checked_at');
        $this->assertSame('https://alpha.example.org', $alpha['url'], 'url');
        $this->assertSame(42, $alpha['players'], 'players');
        $this->assertSame(['name' => 'Round 1', 'starts_at' => '2026-12-29T17:09:00Z', 'ends_at' => '2027-01-28T17:09:00Z'], $alpha['round'], 'round');
        $this->assertSame(['Turns a day' => '24'], $alpha['extra'], 'extra');
        $this->assertSame(false, $games[1]['answering'], 'a game that does not answer');
        $this->assertSame(null, $games[3]['players'], 'hidden counts are null');
        $this->assertSame([false, false], [array_key_exists('game', $games[2]), array_key_exists('round', $games[2])], 'a game with no game and no round has neither');
        foreach ($games as $game) {
            $listing = $game;
            unset($listing['checked_at'], $listing['answering']);
            $this->assertSame($listing, (new \GamesList\Listing\ListingValidator())->validate($listing, is_string($game['url']) ? $game['url'] : ''), 'each entry is a listing');
        }
    }

    /** @return list<array<array-key, mixed>> */
    private function feedGames(Response $response): array
    {
        $data = json_decode($response->body, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['format'] ?? null) !== 1 || !is_array($data['games'] ?? null) || !array_is_list($data['games'])) {
            throw new RuntimeException('not a feed');
        }
        $games = [];
        foreach ($data['games'] as $game) {
            if (!is_array($game)) {
                throw new RuntimeException('an entry is not an object');
            }
            $games[] = $game;
        }
        return $games;
    }
    public function testTheFeedTakesTheSameFiltersAndNamesStayObjects(): void
    {
        $this->setUpSite();
        $names = fn(Response $r): array => array_map(static fn(array $game): mixed => $game['name'], $this->feedGames($r));
        $this->assertSame(['Gamma Traders'], $names($this->site->get('/games.json', ['engine' => 'bnt'])), 'engine');
        $this->assertSame(['Beta Stars'], $names($this->site->get('/games.json', ['game' => 'sovereign', 'engine' => 'realmforge'])), 'game');
        $this->assertSame(['Beta Stars'], $names($this->site->get('/games.json', ['language' => 'de'])), 'language');
        $this->assertSame(['Alpha Baronies', 'Delta Shires', 'Gamma Traders'], $names($this->site->get('/games.json', ['open' => '1'])), 'open');
        $this->assertSame('{"format":1,"games":[]}' . "\n", $this->site->get('/games.json', ['engine' => 'nope'])->body, 'an empty feed');
        $this->site->addGame(['name' => 'Numbers', 'extra' => ['2026' => 'one', 'k' => 'two']], 'https://numbers.example.org');
        $this->site->addGame(['name' => 'Empty', 'extra' => []], 'https://empty.example.org');
        $feed = $this->site->get('/games.json')->body;
        $this->assertContains('"extra":{"2026":"one","k":"two"}', $feed, 'extra is an object, whatever its names');
        $this->assertContains('"extra":{}', $feed, 'an empty extra is an empty object, not a list');
    }

    public function testEveryAnswerCarriesTheSecurityHeaders(): void
    {
        $this->setUpSite();
        $paths = ['/', '/realmforge', '/realmforge/sovereign', '/games.json', '/join', '/leave', '/nothing', '/look/realmforge/style.css', '/look/realmforge/look.json'];
        foreach ($paths as $path) {
            $response = $this->site->get($path);
            $csp = (string) $response->header('Content-Security-Policy');
            $this->assertContains("default-src 'none'", $csp, "{$path}: CSP");
            $this->assertContains("style-src 'self'", $csp, "{$path}: styles only from the list");
            $this->assertContains("img-src 'self'", $csp, "{$path}: pictures only from the list");
            $this->assertContains("frame-ancestors 'none'", $csp, "{$path}: no framing");
            $this->assertContains("form-action 'self'", $csp, "{$path}: forms go to the list");
            $this->assertNotContains('unsafe', $csp, "{$path}: nothing unsafe");
            $this->assertNotContains('script-src', $csp, "{$path}: scripts are not allowed at all");
            $this->assertSame('nosniff', $response->header('X-Content-Type-Options'), "{$path}: nosniff");
            $this->assertSame('strict-origin-when-cross-origin', $response->header('Referrer-Policy'), "{$path}: referrer");
            $this->assertSame('max-age=15552000', $response->header('Strict-Transport-Security'), "{$path}: HSTS over https");
        }
        $this->assertSame(null, $this->site->get('/', [], [], false)->header('Strict-Transport-Security'), 'no HSTS over plain http');
        $this->assertSame(405, $this->site->request('DELETE', '/')->status, 'an error answer');
        $this->assertSame('nosniff', $this->site->request('DELETE', '/')->header('X-Content-Type-Options'), 'also carries them');
    }

    public function testNoPageSetsACookie(): void
    {
        $this->setUpSite();
        foreach (['/', '/realmforge', '/realmforge/sovereign', '/games.json', '/join', '/leave', '/nothing', '/look/realmforge/style.css',
            '/join?url=' . rawurlencode('https://alpha.example.org')] as $path) {
            $parts = explode('?', $path, 2);
            $query = [];
            if (isset($parts[1])) {
                parse_str($parts[1], $query);
            }
            $response = $this->site->get($parts[0], array_map('strval', $query === [] ? [] : ['url' => 'https://nowhere.example.org']));
            $this->assertSame([], $response->cookies, "{$path} sets no cookie");
            $this->assertSame(null, $response->header('Set-Cookie'), "{$path} has no Set-Cookie header");
        }
    }

    public function testEverythingFromAListingIsEscaped(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $evil = '"><script>alert(1)</script>';
        $this->site->addGame([
            'name' => 'N ' . $evil, 'description' => 'D ' . $evil . '<img src=x onerror=alert(2)>', 'language' => 'en',
            'engine' => ['key' => 'realmforge', 'name' => 'E ' . $evil, 'version' => '0.5.0'],
            'game' => ['key' => 'baronies', 'name' => 'G ' . $evil, 'family' => 'F ' . $evil],
            'round' => ['name' => 'R ' . $evil, 'starts_at' => null, 'ends_at' => null],
            'extra' => ['X ' . $evil => 'V ' . $evil],
        ], 'https://evil.example.org');
        foreach (['/', '/realmforge', '/realmforge/baronies'] as $path) {
            $body = $this->site->get($path)->body;
            $this->assertNotContains('<script', $body, "{$path}: no script element");
            $this->assertNotContains('<img src=x', $body, "{$path}: no injected element");
            $this->assertNotContains('onerror=alert(2)>', str_replace('&gt;', '', $body), "{$path}: the handler is text");
            $this->assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $body, "{$path}: it is shown as text");
        }
        $this->assertContains('&quot;&gt;&lt;script&gt;', $this->site->get('/')->body, 'quotes are escaped too');
        $feed = $this->site->get('/games.json')->body;
        $this->assertTrue(json_decode($feed, true) !== null, 'the feed is still JSON');
    }

    public function testAnEngineKeyThatMatchesAFolderOfTheAppCannotBeListed(): void
    {
        $this->site = new TestSite($this->listDatabase());
        $reader = $this->site->reader;
        foreach (['join', 'src', 'config', 'looks', 'docs', 'assets', 'cron'] as $key) {
            $this->site->transport->answer(Fixtures::fileUrl('https://k.example.org'), Fixtures::ok(Fixtures::listing(['engine' => ['key' => $key, 'name' => 'x', 'version' => '1.0.0']], 'https://k.example.org')));
            $result = $reader->read('https://k.example.org');
            $this->assertContains('reserved', $result->reason, "engine key {$key}");
        }
    }
}
