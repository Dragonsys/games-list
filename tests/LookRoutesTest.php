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
}
