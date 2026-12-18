<?php

declare(strict_types=1);

use GamesList\Look\Looks;

final class LooksTest extends TestCase
{
    /** @param array<string, string> $files path under the looks folder => contents */
    private function looks(array $files): Looks
    {
        return new Looks($this->tempTree($files));
    }
    public function testAViewWithNoLookIsPlain(): void
    {
        $looks = $this->looks([]);
        $look = $looks->resolve('realmforge', 'baronies');
        $this->assertSame(null, $look->title, 'title');
        $this->assertSame(null, $look->columns, 'columns');
        $this->assertSame([], $look->styles, 'styles');
        $this->assertSame(null, $look->header, 'header');
        $this->assertSame(null, $look->icon, 'icon');
        $this->assertTrue(!$looks->has('realmforge'), 'no folder');
    }

    public function testAnEngineLookIsRead(): void
    {
        $looks = $this->looks([
            'realmforge/look.json' => '{"title":"RealmForge","intro":"Hello","columns":[{"key":"name","label":"Realm"},{"key":"players","label":"Folk"}]}',
            'realmforge/style.css' => 'body{}',
            'realmforge/header.webp' => 'x',
            'realmforge/icon.png' => 'x',
        ]);
        $look = $looks->resolve('realmforge');
        $this->assertSame('RealmForge', $look->title, 'title');
        $this->assertSame('Hello', $look->intro, 'intro');
        $this->assertSame([['key' => 'name', 'label' => 'Realm'], ['key' => 'players', 'label' => 'Folk']], $look->columns, 'columns');
        $this->assertSame(1, count($look->styles), 'one stylesheet');
        $this->assertTrue(str_starts_with($look->styles[0], '/look/realmforge/style.css?v='), 'its address');
        $this->assertTrue(str_starts_with((string) $look->header, '/look/realmforge/header.webp?v='), 'header');
        $this->assertTrue(str_starts_with((string) $look->icon, '/look/realmforge/icon.png?v='), 'icon');
        $this->assertTrue($looks->has('realmforge'), 'has the engine');
    }

    public function testAGameFallsBackToItsEngineForWhatItLeavesOut(): void
    {
        $looks = $this->looks([
            'realmforge/look.json' => '{"title":"Engine","intro":"Engine intro","columns":[{"key":"name","label":"E"}]}',
            'realmforge/style.css' => 'a{}',
            'realmforge/header.png' => 'x',
            'realmforge/icon.png' => 'x',
            'realmforge/baronies/look.json' => '{"title":"Baronies"}',
            'realmforge/baronies/style.css' => 'b{}',
            'realmforge/baronies/header.jpg' => 'x',
            'realmforge/sovereign/look.json' => '{"columns":[{"key":"round","label":"R"}]}',
        ]);
        $baronies = $looks->resolve('realmforge', 'baronies');
        $this->assertSame('Baronies', $baronies->title, 'the game\'s title');
        $this->assertSame('Engine intro', $baronies->intro, 'the engine\'s intro');
        $this->assertSame([['key' => 'name', 'label' => 'E']], $baronies->columns, 'the engine\'s columns');
        $this->assertTrue(str_starts_with($baronies->styles[0], '/look/realmforge/style.css'), 'the engine\'s stylesheet loads first');
        $this->assertTrue(str_starts_with($baronies->styles[1], '/look/realmforge/baronies/style.css'), 'then the game\'s');
        $this->assertTrue(str_starts_with((string) $baronies->header, '/look/realmforge/baronies/header.jpg'), 'the game\'s header');
        $this->assertTrue(str_starts_with((string) $baronies->icon, '/look/realmforge/icon.png'), 'the engine\'s icon');
        $sovereign = $looks->resolve('realmforge', 'sovereign');
        $this->assertSame('Engine', $sovereign->title, 'a game with no title');
        $this->assertSame([['key' => 'round', 'label' => 'R']], $sovereign->columns, 'a game\'s columns replace the engine\'s');
        $this->assertSame(1, count($sovereign->styles), 'only the engine\'s stylesheet');
        $other = $looks->resolve('realmforge', 'shires');
        $this->assertSame('Engine', $other->title, 'a game with no folder uses the engine\'s look');
        $this->assertTrue($looks->has('realmforge', 'baronies') && !$looks->has('realmforge', 'shires'), 'has');
    }

    public function testABadLookJsonIsIgnored(): void
    {
        $bad = [
            'not json', '[]', '"x"', '{"title":5,"intro":["x"],"columns":"name"}', '{"title":"' . str_repeat('t', 81) . '"}',
            '{"columns":[{"key":"nope","label":"X"},{"key":"name"},{"label":"X"},"name",{"key":"name","label":""},{"key":"name","label":"' . str_repeat('l', 41) . '"}]}',
            '{"intro":"' . str_repeat('i', 1001) . '"}', '',
        ];
        foreach ($bad as $json) {
            $looks = $this->looks(['realmforge/look.json' => $json]);
            $look = $looks->resolve('realmforge');
            $this->assertSame([null, null, null], [$look->title, $look->intro, $look->columns], 'ignored: ' . substr($json, 0, 30));
        }
        $looks = $this->looks(['realmforge/look.json' => '{"columns":[{"key":"nope","label":"X"},{"key":"name","label":"Game"}]}']);
        $this->assertSame([['key' => 'name', 'label' => 'Game']], $looks->resolve('realmforge')->columns, 'unknown columns are dropped, the rest kept');
        $looks = $this->looks(['realmforge/look.json' => '{"title":"T"' . str_repeat(' ', 20000) . '}']);
        $this->assertSame(null, $looks->resolve('realmforge')->title, 'a file over 16 KB is ignored');
    }

    public function testOnlyTheFilesOfALookAreServed(): void
    {
        $looks = $this->looks([
            'realmforge/style.css' => 'a{}', 'realmforge/header.png' => 'png', 'realmforge/background.webp' => 'w', 'realmforge/icon.png' => 'i',
            'realmforge/look.json' => '{}', 'realmforge/notes.txt' => 'x', 'realmforge/script.js' => 'alert(1)', 'realmforge/index.php' => '<?php',
            'realmforge/baronies/style.css' => 'b{}', 'secret.txt' => 'secret',
        ]);
        $css = $looks->file('realmforge', null, 'style.css');
        $this->assertSame('text/css; charset=utf-8', $css['type'] ?? null, 'css type');
        $this->assertSame('image/png', $looks->file('realmforge', null, 'header.png')['type'] ?? null, 'png type');
        $this->assertSame('image/webp', $looks->file('realmforge', null, 'background.webp')['type'] ?? null, 'webp type');
        $this->assertSame('b{}', file_get_contents($looks->file('realmforge', 'baronies', 'style.css')['path'] ?? ''), 'a game\'s file');
        foreach (['look.json', 'notes.txt', 'script.js', 'index.php', 'STYLE.CSS', 'style.css ', 'style.css/', 'style.css.php', 'header.gif', '', '.', '..', 'baronies'] as $name) {
            $this->assertSame(null, $looks->file('realmforge', null, $name), "name {$name} is not served");
        }
        $this->assertSame(null, $looks->file('realmforge', null, 'background.png'), 'a file that is not there');
    }

    public function testAPathCannotLeaveTheLooksFolder(): void
    {
        $looks = $this->looks(['realmforge/style.css' => 'a{}', 'secret.css' => 'secret', 'realmforge/baronies/style.css' => 'b{}']);
        $engines = ['..', '.', '../realmforge', 'realmforge/..', 'realmforge/../..', '.keep', 'Realmforge', 'realmforge ', ' realmforge', "realmforge\0",
            'realmforge%2f..', '..\\realmforge', 'realmforge\\baronies', str_repeat('a', 41), ''];
        foreach ($engines as $engine) {
            $this->assertSame(null, $looks->file($engine, null, 'style.css'), 'engine ' . var_export($engine, true));
            $this->assertSame([], $looks->resolve($engine)->styles, 'no look for ' . var_export($engine, true));
        }
        foreach (['..', '../x', 'baronies/..', 'BARONIES', '.hidden', "x\0"] as $game) {
            $this->assertSame(null, $looks->file('realmforge', $game, 'style.css'), 'game ' . var_export($game, true));
        }
        $this->assertSame(null, $looks->file('realmforge', null, '../secret.css'), 'a name with a dot-dot');
        $this->assertSame(null, $looks->file('realmforge', null, 'baronies/style.css'), 'a name with a slash');
        $this->assertSame(null, $looks->file('realmforge', null, '..%2fsecret.css'), 'an encoded dot-dot');
    }

    public function testTheLooksThatShipAreValid(): void
    {
        $looks = new Looks(dirname(__DIR__) . '/looks');
        foreach (['realmforge', 'bnt-enhanced'] as $engine) {
            $look = $looks->resolve($engine);
            $this->assertTrue($look->title !== null && $look->intro !== null, "{$engine} has a title and an introduction");
            $this->assertTrue($look->columns !== null && count($look->columns) >= 5, "{$engine} has columns");
            $this->assertSame(1, count($look->styles), "{$engine} has a stylesheet");
            $this->assertSame(null, $look->header, "{$engine} has no picture");
            $css = (string) file_get_contents(dirname(__DIR__) . "/looks/{$engine}/style.css");
            $this->assertNotContains('@import', $css, "{$engine} style.css imports nothing");
            $this->assertNotContains('url(', $css, "{$engine} style.css loads nothing");
            $this->assertSame(['look.json', 'style.css'], array_values(array_diff(scandir(dirname(__DIR__) . "/looks/{$engine}") ?: [], ['.', '..'])), "{$engine} has no pictures");
        }
    }
}
