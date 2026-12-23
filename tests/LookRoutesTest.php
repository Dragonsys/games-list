<?php

declare(strict_types=1);

final class LookRoutesTest extends TestCase
{
    private function site(): TestSite
    {
        $root = $this->tempTree([
            'realmforge/style.css' => 'body{color:#111}',
            'realmforge/header.png' => "\x89PNG-engine",
            'realmforge/look.json' => '{"title":"Realms"}',
            'realmforge/baronies/style.css' => 'h1{color:#222}',
            'realmforge/baronies/background.webp' => 'RIFF-webp',
            'realmforge/baronies/look.json' => '{"title":"Baronies"}',
            'realmforge/secret.txt' => 'not a look file',
            'plain.css' => 'outside',
        ]);
        return new TestSite($this->listDatabase(), looksRoot: $root);
    }
    public function testTheFilesOfALookAreServedWithTheirTypes(): void
    {
        $site = $this->site();
        $css = $site->get('/look/realmforge/style.css');
        $this->assertSame(200, $css->status, 'css status');
        $this->assertSame('body{color:#111}', $css->body, 'css body');
        $this->assertSame('text/css; charset=utf-8', $css->header('Content-Type'), 'css type');
        $this->assertSame('nosniff', $css->header('X-Content-Type-Options'), 'nosniff');
        $this->assertSame('public, max-age=3600', $css->header('Cache-Control'), 'cached for an hour');
        $this->assertSame([], $css->cookies, 'no cookie');
        $this->assertSame('image/png', $site->get('/look/realmforge/header.png')->header('Content-Type'), 'png');
        $game = $site->get('/look/realmforge/baronies/background.webp');
        $this->assertSame(200, $game->status, 'a game\'s file');
        $this->assertSame('image/webp', $game->header('Content-Type'), 'webp');
        $this->assertSame(200, $site->request('HEAD', '/look/realmforge/style.css')->status, 'HEAD');
    }

    public function testOtherFilesAndOtherPathsAreNotFound(): void
    {
        $site = $this->site();
        foreach ([
            '/look/realmforge/look.json', '/look/realmforge/secret.txt', '/look/realmforge/baronies/look.json', '/look/realmforge/missing.css',
            '/look/realmforge/background.webp', '/look/nothing/style.css', '/look/realmforge/nothing/style.css',
            '/look/realmforge/../plain.css', '/look/../plain.css', '/look/realmforge/baronies/../style.css', '/look/%2e%2e/plain.css',
            '/look/realmforge/%2e%2e/plain.css', '/look/realmforge%2f..%2fplain.css', '/look/realmforge/..%2fplain.css', '/look/realmforge/style.css/x/y',
            '/look/.keep/style.css', '/look/realmforge/baronies', '/look/realmforge/STYLE.CSS', '/look//realmforge/style.css',
            '/look/realmforge\\style.css', '/look/realmforge/style.css%00.png',
        ] as $path) {
            $this->assertSame(404, $site->get($path)->status, "{$path} is not found");
        }
    }

    public function testALookShowsInTheViewWithItsOwnFiles(): void
    {
        $site = $this->site();
        $site->addGame();
        $body = $site->get('/realmforge/baronies')->body;
        $this->assertContains('<title>Baronies - Dragonsys Games</title>', $body, 'the game\'s title');
        $this->assertContains('href="/look/realmforge/style.css?v=', $body, 'the engine\'s stylesheet');
        $this->assertContains('href="/look/realmforge/baronies/style.css?v=', $body, 'then the game\'s');
        $this->assertTrue(strpos($body, '/look/realmforge/style.css') < strpos($body, '/look/realmforge/baronies/style.css'), 'in that order');
        $this->assertContains('<img class="look-header" src="/look/realmforge/header.png?v=', $body, 'the engine\'s header picture');
        $this->assertTrue(strpos($body, '/assets/default.css') < strpos($body, '/look/realmforge/style.css'), 'the plain look loads first');
        $this->assertNotContains('background.webp', $body, 'a background is only used from a stylesheet');
    }
    public function testALogoHidesTheHeadingFromTheEyeButNotFromScreenReaders(): void
    {
        $header = pack('NNCCCCC', 600, 150, 8, 6, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $header . pack('N', crc32('IHDR' . $header));
        $site = new TestSite($this->listDatabase(), looksRoot: $this->tempTree([
            'realmforge/look.json' => '{"title":"Realms"}',
            'realmforge/logo.png' => $png,
            'realmforge/icon.png' => $png,
            'realmforge/baronies/look.json' => '{"title":"Baronies","show_title":true}',
            'realmforge/shires/look.json' => '{"title":"Shires"}',
            'sovereign/look.json' => '{"title":"Sovereign"}',
            'sovereign/stars/look.json' => '{"show_title":false}',
        ]));
        $site->addGame();
        $engine = $site->get('/realmforge')->body;
        $this->assertContains('<h1 class="visually-hidden">Realms</h1>', $engine, 'the heading stays, hidden, with no icon in it');
        $this->assertContains('<title>Realms - Dragonsys Games</title>', $engine, 'the page title is unchanged');
        $this->assertNotContains('look-icon', $engine, 'the icon goes with the hidden heading');
        $shires = $site->get('/realmforge/shires')->body;
        $this->assertContains('<h1 class="visually-hidden">Shires</h1>', $shires, 'a game takes the engine\'s logo, so its heading is hidden too');
        $baronies = $site->get('/realmforge/baronies')->body;
        $this->assertContains('<h1><img class="look-icon"', $baronies, 'show_title true shows it, with the icon');
        $this->assertContains('Baronies</h1>', $baronies, 'and the heading');
        $this->assertNotContains('visually-hidden', $baronies, 'nothing hidden');
        $this->assertContains('<title>Baronies - Dragonsys Games</title>', $baronies, 'the page title');
        $this->assertContains('<h1>Sovereign</h1>', $site->get('/sovereign')->body, 'no logo: shown');
    }

    public function testShowTitleFalseHidesAHeadingWithoutALogo(): void
    {
        $site = new TestSite($this->listDatabase(), looksRoot: $this->tempTree([
            'realmforge/look.json' => '{"title":"Realms","show_title":false}',
        ]));
        $site->addGame();
        $this->assertContains('<h1 class="visually-hidden">Realms</h1>', $site->get('/realmforge')->body, 'hidden on request');
        $this->assertContains('<title>Realms - Dragonsys Games</title>', $site->get('/realmforge')->body, 'the page title stays');
        $this->assertContains('<h1>Complete Games List</h1>', $site->get('/')->body, 'the list\'s own page is not a look');
    }

    public function testOtherPagesKeepTheirHeadingWhateverTheLookSays(): void
    {
        $site = new TestSite($this->listDatabase(), looksRoot: $this->tempTree([
            'realmforge/look.json' => '{"show_title":false}',
            'realmforge/logo.webp' => 'x',
        ]));
        $this->assertContains('<h1>Add a game</h1>', $site->get('/join')->body, 'the join form');
        $this->assertContains('<h1>Not found</h1>', $site->get('/nothing-here')->body, 'a missing page');
        $this->assertContains('<h1>Privacy policy</h1>', $site->get('/privacy')->body, 'the privacy policy');
    }

    public function testALooksLogoTakesThePlaceOfTheSitesLogo(): void
    {
        $header = pack('NNCCCCC', 600, 150, 8, 6, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $header . pack('N', crc32('IHDR' . $header));
        $site = new TestSite($this->listDatabase(), looksRoot: $this->tempTree([
            'realmforge/look.json' => '{"title":"Realms"}',
            'realmforge/logo.png' => $png,
            'realmforge/baronies/look.json' => '{"title":"Baronies"}',
            'realmforge/baronies/logo.webp' => 'not readable as a picture',
        ]));
        $site->addGame();
        $engine = $site->get('/realmforge')->body;
        $this->assertTrue(preg_match('~<p class="site-name"><a href="/" aria-label="Dragonsys Games"><img class="site-logo look-logo" src="/look/realmforge/logo\.png\?v=\d+" width="600" height="150" alt=""></a></p>~', $engine) === 1, 'the look\'s logo in the site-name link, named by the link');
        $this->assertNotContains('/assets/logo.webp', $engine, 'in place of the site\'s logo');
        $game = $site->get('/realmforge/baronies')->body;
        $this->assertTrue(preg_match('~<a href="/" aria-label="Dragonsys Games"><img class="site-logo look-logo" src="/look/realmforge/baronies/logo\.webp\?v=\d+" alt=""></a>~', $game) === 1, 'a game\'s own logo, with no size when it cannot be read');
        $this->assertNotContains('/assets/logo.webp', $game, 'the site\'s logo is gone here too');
        $home = $site->get('/')->body;
        $this->assertContains('<a href="/"><img class="site-logo" src="/assets/logo.webp" srcset="/assets/logo.webp 1200w, /assets/logo-2x.webp 2000w" sizes="(min-width: 40rem) 24rem, 75vw" width="1200" height="400" alt="Dragonsys Games"></a>', $home, 'the list\'s own page keeps the Dragonsys Games logo');
        $this->assertNotContains('look-logo', $home, 'and no look logo');
    }
}
