<?php

declare(strict_types=1);

use GamesList\Data\StoredGame;
use GamesList\Listing\ListingValidator;
use GamesList\Web\GameTable;

final class GameTableTest extends TestCase
{
    /**
     * @param array<string, mixed> $changes
     */
    private function game(array $changes = [], ?int $failedSince = null): StoredGame
    {
        $listing = (new ListingValidator())->validate(Fixtures::listing($changes), 'https://game.example.org');
        return new StoredGame(1, 'https://game.example.org', $listing, 1000, 2000, 2000, $failedSince, null);
    }

    /**
     * @param array<string, mixed> $changes
     * @param list<array{key: string, label: string}>|null $columns
     */
    private function html(array $changes = [], ?array $columns = null, ?int $failedSince = null): string
    {
        return GameTable::render([$this->game($changes, $failedSince)], $columns);
    }

    public function testOneRowForEachGameWithAHeaderRowOfLabels(): void
    {
        $html = $this->html();
        $this->assertSame(2, substr_count($html, '<tr'), 'a header row and one row');
        $this->assertContains('<table class="games"><thead><tr><th scope="col" class="col-name">Game</th>', $html, 'a real table');
        foreach (['Engine and game', 'Sign-up', 'Players', 'Round', 'Language', 'Last checked', 'Details'] as $label) {
            $this->assertContains('>' . $label . '</th>', $html, $label);
        }
        $this->assertNotContains('>About</th>', $html, 'the description has no column of its own');
        foreach (['<ol', '<li', 'style="', '<script', 'data-label'] as $bad) {
            $this->assertNotContains($bad, $html, $bad);
        }
    }

    public function testTheDescriptionSitsUnderTheNameInTheNameColumn(): void
    {
        $html = $this->html();
        $this->assertTrue(preg_match('~<td class="col-name"><a class="game-link"[^>]*>[^<]*</a><p class="description">[^<]*</p></td>~', $html) === 1, 'name link, then the description, in one cell');
    }

    public function testAnotherLookDecidesTheColumnsTheirOrderAndLabels(): void
    {
        $html = $this->html([], [['key' => 'language', 'label' => 'Tongue'], ['key' => 'name', 'label' => 'Title'], ['key' => 'players', 'label' => 'Empires']]);
        $this->assertTrue(strpos($html, '>Tongue</th>') < strpos($html, '>Title</th>') && strpos($html, '>Title</th>') < strpos($html, '>Empires</th>'), 'the look\'s order');
        foreach (['>Round</th>', '>Last checked</th>', '>Sign-up</th>', 'class="description"'] as $left) {
            $this->assertNotContains($left, $html, $left . ' is left out');
        }
        $this->assertContains('class="description"', $this->html([], [['key' => 'name', 'label' => 'Title'], ['key' => 'description', 'label' => 'About']]), 'the description shows when the look lists it');
    }

    public function testALookCanLeaveOutTheNameOrTheDescription(): void
    {
        $noName = $this->html([], [['key' => 'description', 'label' => 'About'], ['key' => 'players', 'label' => 'Players']]);
        $this->assertNotContains('game-link', $noName, 'no name link');
        $this->assertContains('class="description"', $noName, 'the description stays, in a name column');
        $noDescription = $this->html([], [['key' => 'name', 'label' => 'Game'], ['key' => 'players', 'label' => 'Players']]);
        $this->assertNotContains('class="description"', $noDescription, 'no description');
        $this->assertContains('game-link', $noDescription, 'the name stays');
    }

    public function testHiddenCountsAndAMissingRound(): void
    {
        $hidden = $this->html(['players' => null, 'active_players' => null, 'round' => null]);
        $this->assertContains('<td class="col-players"><span class="hidden-counts">hidden</span></td>', $hidden, 'hidden counts');
        $this->assertContains('<td class="col-round"><span class="none">-</span></td>', $hidden, 'no round');
    }

    public function testANotAnsweringGameIsMarkedInItsRow(): void
    {
        $html = $this->html([], null, 1_799_000_000);
        $this->assertContains('<tr class="not-answering">', $html, 'the row');
        $this->assertContains('<span class="badge">Not answering since 20', $html, 'the badge, with since when');
        $this->assertNotContains('not-answering', $this->html(), 'an answering game has no mark');
        $noName = GameTable::render([$this->game([], 1_799_000_000)], [['key' => 'players', 'label' => 'Players']]);
        $this->assertContains('<td class="col-players"><span class="badge">Not answering', $noName, 'the badge shows even when the name is not a column');
    }

    public function testSignupPillsAndEscaping(): void
    {
        $html = $this->html(['signup_open' => false, 'name' => '<b>"x"</b>', 'extra' => ['<i>k</i>' => '<u>v</u>']]);
        $this->assertContains('<span class="pill pill-closed">Closed</span>', $html, 'closed');
        foreach (['<b>', '<u>', '<i>'] as $tag) {
            $this->assertNotContains($tag, $html, $tag . ' is escaped');
        }
        $this->assertContains('&lt;i&gt;k&lt;/i&gt;', $html, 'as text');
    }
}
