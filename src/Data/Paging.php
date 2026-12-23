<?php

declare(strict_types=1);

namespace GamesList\Data;

/**
 * Which slice of the list a visitor sees: the page, how many games a page holds, and how many games there are. Nothing
 * a visitor sends can make it fail. A bad value falls back to the default, and a page past the end shows the last one.
 */
final class Paging
{
    /** How many games a page holds when the configuration does not say. */
    public const int DEFAULT_PER_PAGE = 25;

    /** The most a configured default may be. */
    public const int MAX_PER_PAGE = 500;

    /** What a visitor can choose from; the configured default joins it when it is not one of these. */
    private const array CHOICES = [10, 25, 50, 100];

    private function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly int $default,
        public readonly int $total,
    ) {
    }

    /** The configured number of games a page, or 25 when it is missing or not a whole number from 1 to 500. */
    public static function defaultFrom(?int $configured): int
    {
        return $configured !== null && $configured >= 1 && $configured <= self::MAX_PER_PAGE ? $configured : self::DEFAULT_PER_PAGE;
    }

    /**
     * The page sizes a visitor is offered, smallest first.
     *
     * @return non-empty-list<int>
     */
    public static function choices(int $default): array
    {
        $choices = self::CHOICES;
        if (!in_array($default, $choices, true)) {
            $choices[] = $default;
            sort($choices);
        }
        return $choices;
    }

    /**
     * Reads `page` and `per_page` from the query. The total is not known yet: call withTotal() once it is.
     *
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query, int $default): self
    {
        $default = self::defaultFrom($default);
        $perPage = self::whole($query['per_page'] ?? null);
        $perPage = $perPage !== null && in_array($perPage, self::choices($default), true) ? $perPage : $default;
        $page = self::whole($query['page'] ?? null);
        return new self($page === null || $page < 1 ? 1 : $page, $perPage, $default, 0);
    }

    /** The same paging for a list of this many games, with the page held to the last one that exists. */
    public function withTotal(int $total): self
    {
        $total = max(0, $total);
        $last = max(1, intdiv($total + $this->perPage - 1, $this->perPage));
        return new self(min($this->page, $last), $this->perPage, $this->default, $total);
    }

    /** @return non-empty-list<int> */
    public function offered(): array
    {
        return self::choices($this->default);
    }

    public function pages(): int
    {
        return max(1, intdiv($this->total + $this->perPage - 1, $this->perPage));
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** The number of the first game on the page (0 when the list is empty). */
    public function first(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    /** The number of the last game on the page. */
    public function last(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }

    /**
     * The page numbers to link: the first, the last and a few around the current one. A null stands for a gap of two
     * or more pages (a gap of one page shows that page instead).
     *
     * @return list<int|null>
     */
    public function numbers(int $around = 2): array
    {
        $last = $this->pages();
        $show = [1 => true, $last => true];
        for ($page = max(1, $this->page - $around); $page <= min($last, $this->page + $around); $page++) {
            $show[$page] = true;
        }
        $numbers = array_keys($show);
        sort($numbers);
        $list = [];
        $before = 0;
        foreach ($numbers as $number) {
            if ($before !== 0 && $number - $before === 2) {
                $list[] = $before + 1;
            } elseif ($before !== 0 && $number - $before > 2) {
                $list[] = null;
            }
            $list[] = $number;
            $before = $number;
        }
        return $list;
    }

    /** A whole number written in digits, or null. A number too big to matter is held to a size that is still past any end. */
    private static function whole(mixed $value): ?int
    {
        if (!is_string($value) || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return null;
        }
        return strlen($value) > 9 ? 999_999_999 : (int) $value;
    }
}
