<?php

declare(strict_types=1);

use GamesList\Data\Paging;
use GamesList\Web\Pager;

/** The controls under the table, built on their own. No database needed. */
final class PagerTest extends TestCase
{
    /**
     * @param array<string, string> $query
     * @param array<string, string> $filters
     */
    private function render(array $query, int $total, array $filters = [], int $default = 25, string $action = '/'): string
    {
        return Pager::render(Paging::fromQuery($query, $default)->withTotal($total), $action, $filters);
    }

    public function testASmallListShowsNothing(): void
    {
        $this->assertSame('', $this->render([], 0), 'empty');
        $this->assertSame('', $this->render([], 10), 'no more than the smallest choice');
        $this->assertContains('per_page', $this->render([], 11), 'one more game offers the choice');
    }

    public function testTheSummaryNamesTheGamesOnThePage(): void
    {
        $this->assertContains('<p class="pager-summary">Games 26&ndash;50 of 112</p>', $this->render(['page' => '2'], 112), 'the middle');
        $this->assertContains('Games 101&ndash;112 of 112', $this->render(['page' => '5'], 112), 'a short last page');
        $this->assertContains('<p class="pager-summary">Game 26 of 26</p>', $this->render(['page' => '2'], 26), 'a last page of one game');
    }

    public function testTheCurrentPageIsNotALinkAndLinksKeepTheFilters(): void
    {
        $html = $this->render(['page' => '3'], 500, ['language' => 'de', 'open' => '1'], 25, '/realmforge');
        $this->assertContains('<nav class="pager-pages" aria-label="Pages">', $html, 'a labelled nav');
        $this->assertContains('<span class="current" aria-current="page">3</span>', $html, 'the current page');
        $this->assertNotContains('>3</a>', $html, 'it has no link');
        $this->assertContains('<a href="/realmforge?language=de&amp;open=1&amp;page=2" aria-label="Page 2">2</a>', $html, 'a page link keeps the filters');
        $this->assertContains('<a class="pager-step" rel="prev" href="/realmforge?language=de&amp;open=1&amp;page=2">Previous</a>', $html, 'previous');
        $this->assertContains('<a class="pager-step" rel="next" href="/realmforge?language=de&amp;open=1&amp;page=4">Next</a>', $html, 'next');
        $this->assertContains('<a href="/realmforge?language=de&amp;open=1" aria-label="Page 1">1</a>', $html, 'page 1 has no page parameter');
        $this->assertContains('<a href="/realmforge?language=de&amp;open=1&amp;page=20" aria-label="Page 20">20</a>', $html, 'the last page');
        $this->assertContains('<span class="ellipsis">&hellip;</span>', $html, 'a gap before the last page');
    }

    public function testThePageSizeIsKeptInLinksOnlyWhenItIsNotTheDefault(): void
    {
        $plain = $this->render(['page' => '2'], 112);
        $this->assertNotContains('per_page=', substr($plain, 0, (int) strpos($plain, '<form')), 'no per_page in the links');
        $this->assertContains('href="/" aria-label="Page 1"', $plain, 'page 1 is the bare address');
        $this->assertContains('href="/?page=3" aria-label="Page 3"', $plain, 'a later page');
        $fifty = $this->render(['page' => '2', 'per_page' => '50'], 212);
        $this->assertContains('href="/?per_page=50" aria-label="Page 1"', $fifty, 'page 1 keeps the size');
        $this->assertContains('href="/?per_page=50&amp;page=3" aria-label="Page 3"', $fifty, 'and so do the others');
    }

    public function testTheFirstAndLastPagesHaveOnlyOneStep(): void
    {
        $first = $this->render([], 112);
        $this->assertNotContains('rel="prev"', $first, 'no previous on page 1');
        $this->assertContains('rel="next"', $first, 'next on page 1');
        $last = $this->render(['page' => '5'], 112);
        $this->assertContains('rel="prev"', $last, 'previous on the last page');
        $this->assertNotContains('rel="next"', $last, 'no next on the last page');
    }

    public function testOnePageHasTheSizeChoiceButNoPageLinks(): void
    {
        $html = $this->render(['per_page' => '50'], 30);
        $this->assertNotContains('<nav', $html, 'no page links');
        $this->assertNotContains('aria-current', $html, 'no current page');
        $this->assertContains('Games 1&ndash;30 of 30', $html, 'the summary stays');
        $this->assertContains('<form class="per-page" method="get" action="/">', $html, 'the choice stays');
    }

    public function testTheSizeChoiceIsAGetFormThatCarriesTheFilters(): void
    {
        $html = $this->render(['page' => '2', 'per_page' => '50'], 212, ['engine' => 'bnt-enhanced', 'language' => 'de']);
        $this->assertContains('<input type="hidden" name="engine" value="bnt-enhanced"><input type="hidden" name="language" value="de">', $html, 'the filters are hidden fields');
        $this->assertNotContains('name="page"', $html, 'a new size starts at page 1');
        $this->assertContains('<select name="per_page"><option value="10">10</option><option value="25">25</option><option value="50" selected>50</option><option value="100">100</option></select>', $html, 'the choices, with the current one chosen');
        $this->assertContains('<button type="submit">Show</button>', $html, 'a button, since there is no script');
    }

    public function testANonStandardDefaultIsOffered(): void
    {
        $html = $this->render([], 300, [], 40);
        $this->assertContains('<option value="25">25</option><option value="40" selected>40</option><option value="50">50</option>', $html, 'in its place, and chosen');
        $this->assertContains('Games 1&ndash;40 of 300', $html, 'it sets the page size');
    }

    public function testEverythingIsEscaped(): void
    {
        $html = $this->render(['page' => '2'], 112, ['language' => '"><b>x</b>'], 25, '/a"b');
        $this->assertNotContains('<b>', $html, 'no markup');
        $this->assertContains('value="&quot;&gt;&lt;b&gt;x&lt;/b&gt;"', $html, 'the hidden field');
        $this->assertContains('action="/a&quot;b"', $html, 'the action');
        $this->assertContains('href="/a&quot;b?language=%22%3E%3Cb%3Ex%3C%2Fb%3E"', $html, 'the links encode the value');
    }
}
