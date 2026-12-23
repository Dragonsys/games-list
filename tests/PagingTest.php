<?php

declare(strict_types=1);

use GamesList\Data\Paging;

/** The page and page size a visitor asks for, and the numbers worked out from them. No database needed. */
final class PagingTest extends TestCase
{
    public function testTheConfiguredDefaultIsAWholeNumberFromOneTo500(): void
    {
        $this->assertSame(25, Paging::defaultFrom(null), 'missing');
        foreach ([0, -3, 501, 100000] as $bad) {
            $this->assertSame(25, Paging::defaultFrom($bad), "{$bad} is out of range");
        }
        foreach ([1, 10, 40, 500] as $good) {
            $this->assertSame($good, Paging::defaultFrom($good), "{$good} is kept");
        }
    }

    public function testTheChoicesAreTheStandardSetPlusANonStandardDefaultInOrder(): void
    {
        $this->assertSame([10, 25, 50, 100], Paging::choices(25), 'the usual default');
        $this->assertSame([10, 25, 50, 100], Paging::choices(100), 'a default that is a choice already');
        $this->assertSame([10, 25, 40, 50, 100], Paging::choices(40), 'a default between two choices');
        $this->assertSame([5, 10, 25, 50, 100], Paging::choices(5), 'a small default goes first');
        $this->assertSame([10, 25, 50, 100, 500], Paging::choices(500), 'a big default goes last');
    }

    public function testNothingIsAskedForByDefault(): void
    {
        $paging = Paging::fromQuery([], 25);
        $this->assertSame(1, $paging->page, 'page 1');
        $this->assertSame(25, $paging->perPage, 'the default size');
        $this->assertSame(25, $paging->default, 'it knows the default');
    }

    public function testAnOfferedSizeIsTaken(): void
    {
        foreach ([10, 25, 50, 100] as $size) {
            $this->assertSame($size, Paging::fromQuery(['per_page' => (string) $size], 25)->perPage, "per_page={$size}");
        }
        $this->assertSame(40, Paging::fromQuery(['per_page' => '40'], 40)->perPage, 'the configured default is offered');
        $this->assertSame(10, Paging::fromQuery(['per_page' => '10'], 40)->perPage, 'and the usual sizes stay');
        $this->assertSame(40, Paging::fromQuery([], 40)->perPage, 'a configured default is used when nothing is asked');
    }

    public function testASizeThatIsNotOfferedFallsBackToTheDefault(): void
    {
        foreach (['40', '0', '-5', '7', '101', '500', '10.5', '1e2', 'abc', '', ' 10', '10 ', '+10', '99999999999999999999'] as $bad) {
            $this->assertSame(25, Paging::fromQuery(['per_page' => $bad], 25)->perPage, 'per_page=' . $bad);
        }
        $this->assertSame(25, Paging::fromQuery(['per_page' => ['10']], 25)->perPage, 'an array');
        $this->assertSame(25, Paging::fromQuery(['per_page' => 10], 25)->perPage, 'not text');
        $this->assertSame(25, Paging::fromQuery([], 0)->perPage, 'a bad configured default counts as 25');
        $this->assertSame(25, Paging::fromQuery(['per_page' => '500'], 900)->perPage, '500 is not offered when the default was refused');
    }

    public function testAPageIsAWholeNumberFromOne(): void
    {
        $this->assertSame(3, Paging::fromQuery(['page' => '3'], 25)->page, 'page 3');
        $this->assertSame(7, Paging::fromQuery(['page' => '007'], 25)->page, 'leading zeros');
        foreach (['0', '-1', 'abc', '2.5', '', ' 2', '2 ', '+2', '1e1', '0x10'] as $bad) {
            $this->assertSame(1, Paging::fromQuery(['page' => $bad], 25)->page, 'page=' . $bad);
        }
        $this->assertSame(1, Paging::fromQuery(['page' => ['2']], 25)->page, 'an array');
        $this->assertSame(1, Paging::fromQuery(['page' => 2], 25)->page, 'not text');
    }

    public function testAPagePastTheEndShowsTheLastPage(): void
    {
        $paging = Paging::fromQuery(['page' => '6'], 25)->withTotal(112);
        $this->assertSame(5, $paging->pages(), 'five pages hold 112 games');
        $this->assertSame(5, $paging->page, 'page 6 shows page 5');
        $this->assertSame(100, $paging->offset(), 'the offset');
        $this->assertSame(101, $paging->first(), 'first');
        $this->assertSame(112, $paging->last(), 'last');
        $this->assertSame(5, Paging::fromQuery(['page' => '99999999999999999999'], 25)->withTotal(112)->page, 'a huge number');
        $this->assertSame(1, Paging::fromQuery(['page' => '4'], 25)->withTotal(25)->page, 'one full page');
        $this->assertSame(2, Paging::fromQuery(['page' => '4'], 25)->withTotal(26)->page, 'one game over');
    }

    public function testAnEmptyListIsPageOneWithNothingOnIt(): void
    {
        $paging = Paging::fromQuery(['page' => '3'], 25)->withTotal(0);
        $this->assertSame(1, $paging->page, 'page 1');
        $this->assertSame(1, $paging->pages(), 'one page');
        $this->assertSame(0, $paging->offset(), 'offset');
        $this->assertSame(0, $paging->first(), 'first');
        $this->assertSame(0, $paging->last(), 'last');
    }

    public function testASmallPageSizeChangesTheNumbers(): void
    {
        $paging = Paging::fromQuery(['page' => '2', 'per_page' => '10'], 25)->withTotal(112);
        $this->assertSame(12, $paging->pages(), 'pages');
        $this->assertSame(10, $paging->offset(), 'offset');
        $this->assertSame(11, $paging->first(), 'first');
        $this->assertSame(20, $paging->last(), 'last');
    }

    public function testThePageNumbersToLink(): void
    {
        $at = static fn(int $page, int $total): array => Paging::fromQuery(['page' => (string) $page, 'per_page' => '10'], 25)->withTotal($total)->numbers();
        $this->assertSame([1], $at(1, 5), 'one page');
        $this->assertSame([1, 2, 3, 4, 5], $at(3, 50), 'few pages: all of them');
        $this->assertSame([1, 2, 3, null, 20], $at(1, 200), 'the first of many');
        $this->assertSame([1, 2, 3, 4, 5, null, 20], $at(3, 200), 'near the start');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, null, 20], $at(5, 200), 'a gap of one page shows the page, not an ellipsis');
        $this->assertSame([1, null, 8, 9, 10, 11, 12, null, 20], $at(10, 200), 'in the middle: two ellipses');
        $this->assertSame([1, null, 16, 17, 18, 19, 20], $at(18, 200), 'near the end');
        $this->assertSame([1, null, 18, 19, 20], $at(20, 200), 'the last of many');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], $at(5, 90), 'nine pages fit without a gap');
    }
}
