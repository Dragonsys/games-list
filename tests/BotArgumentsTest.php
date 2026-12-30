<?php

declare(strict_types=1);

use GamesList\Wiki\BotArguments;
use GamesList\Wiki\BotProblem;
use GamesList\Wiki\BotReport;

final class BotArgumentsTest extends TestCase
{
    public function testACommandAndItsOptionsAreSplit(): void
    {
        $args = BotArguments::parse(['--bot', 'logd', 'put', 'LoGD:Forest', 'forest.wiki', '--summary=Add monsters']);
        $this->assertSame('put', $args->command, 'command');
        $this->assertSame(['LoGD:Forest', 'forest.wiki'], $args->positional, 'positional');
        $this->assertSame('logd', $args->option('bot'), 'bot');
        $this->assertSame('Add monsters', $args->option('summary'), 'summary after an equals sign');
        $this->assertSame(null, $args->option('reason'), 'unset option');
    }

    public function testOptionsMayComeAnywhereAndFlagsTakeNoValue(): void
    {
        $args = BotArguments::parse(['upload', 'a.webp', 'A.webp', '--replace', '--bot', 'bnt', '--description-file', 'd.txt']);
        $this->assertTrue($args->flag('replace'), 'replace is on');
        $this->assertSame('d.txt', $args->option('description-file'), 'a value after the positionals');
        $this->assertSame(['a.webp', 'A.webp'], $args->positional, 'flags do not eat positionals');
    }

    public function testWrongUseIsRefused(): void
    {
        $cases = [
            [[], 'Give a command'],
            [['--bot', 'x', 'frobnicate'], 'Unknown command'],
            [['get', 'A'], '--bot NAME is required'],
            [['--bot', 'x', 'get'], 'takes 1 value'],
            [['--bot', 'x', 'get', 'A', 'B'], 'takes 1 value'],
            [['--bot', 'x', 'whoami', '--summary', 's'], 'not an option of "whoami"'],
            [['--bot', 'x', 'delete', 'A'], 'needs --reason'],
            [['--bot', 'x', 'get', 'A', '--api'], 'needs a value'],
            [['--bot', 'x', 'upload', 'a', 'b', '--replace=yes'], 'takes no value'],
        ];
        foreach ($cases as [$arguments, $fragment]) {
            $this->assertThrows(fn() => BotArguments::parse($arguments), BotProblem::class, $fragment, implode(' ', $arguments));
        }
    }

    public function testUsageErrorsCarryTheUsageExitStatus(): void
    {
        try {
            BotArguments::parse([]);
        } catch (BotProblem $e) {
            $this->assertSame(BotProblem::USAGE, $e->getCode(), 'exit status 2');
            return;
        }
        throw new RuntimeException('expected a BotProblem');
    }

    public function testTheReportLinesAreReadable(): void
    {
        $this->assertSame('saved Main Page (new)', BotReport::saved('Main Page', true, false), 'new');
        $this->assertSame('saved Main Page (changed)', BotReport::saved('Main Page', false, false), 'changed');
        $this->assertSame('saved Main Page (no change)', BotReport::saved('Main Page', false, true), 'no change');
        $lines = BotReport::whoami([
            'name' => 'Logd@sessions',
            'groups' => ['logd-bot', '*', 'user'],
            'rights' => ['read', 'edit', 'upload', 'edit-logd', 'createpage', 'viewmywatchlist'],
        ]);
        $this->assertSame([
            'user: Logd@sessions',
            'groups: logd-bot, *, user',
            'rights: createpage, edit, edit-logd, upload',
        ], $lines, 'whoami keeps only the editing rights');
        $this->assertContains('not signed in', implode("\n", BotReport::whoami(['name' => '203.0.113.9', 'anon' => true])), 'an anonymous session is called out');
    }
}
