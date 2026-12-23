<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Data\Paging;

/**
 * What goes under the table when the list has more games than the smallest page size: where the page sits in the list,
 * links to the other pages, and a small form to choose how many games a page holds. All of it is plain links and a GET
 * form, so it works without script. Links keep the filters and a page size that is not the default, and leave out a
 * `page` of 1 and a `per_page` that is the default.
 */
final class Pager
{
    /**
     * @param string $action The page the links and the form go to (the view's own address).
     * @param array<string, string> $query The filters to keep, as query parameters (not the ones the address already holds).
     */
    public static function render(Paging $paging, string $action, array $query): string
    {
        if ($paging->total <= min($paging->offered())) {
            return '';
        }
        $html = '<div class="pager"><p class="pager-summary">' . self::summary($paging) . '</p>';
        if ($paging->pages() > 1) {
            $html .= self::pages($paging, $action, $query);
        }
        return $html . self::perPage($paging, $action, $query) . '</div>';
    }

    /** `Games 26-50 of 112`; the numbers are the games' places in the list. */
    public static function summary(Paging $paging): string
    {
        if ($paging->first() === $paging->last()) {
            return 'Game ' . $paging->first() . ' of ' . $paging->total;
        }
        return 'Games ' . $paging->first() . '&ndash;' . $paging->last() . ' of ' . $paging->total;
    }

    /**
     * The address of a page, escaped for an attribute.
     *
     * @param array<string, string> $query The filters to keep.
     */
    public static function address(Paging $paging, string $action, array $query, int $page): string
    {
        if ($paging->perPage !== $paging->default) {
            $query['per_page'] = (string) $paging->perPage;
        }
        if ($page > 1) {
            $query['page'] = (string) $page;
        }
        $string = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return Html::e($action . ($string === '' ? '' : '?' . $string));
    }

    /** @param array<string, string> $query */
    private static function pages(Paging $paging, string $action, array $query): string
    {
        $html = '<nav class="pager-pages" aria-label="Pages">';
        if ($paging->page > 1) {
            $html .= '<a class="pager-step" rel="prev" href="' . self::address($paging, $action, $query, $paging->page - 1) . '">Previous</a>';
        }
        foreach ($paging->numbers() as $number) {
            if ($number === null) {
                $html .= '<span class="ellipsis">&hellip;</span>';
            } elseif ($number === $paging->page) {
                $html .= '<span class="current" aria-current="page">' . $number . '</span>';
            } else {
                $html .= '<a href="' . self::address($paging, $action, $query, $number) . '" aria-label="Page ' . $number . '">' . $number . '</a>';
            }
        }
        if ($paging->page < $paging->pages()) {
            $html .= '<a class="pager-step" rel="next" href="' . self::address($paging, $action, $query, $paging->page + 1) . '">Next</a>';
        }
        return $html . '</nav>';
    }

    /** @param array<string, string> $query */
    private static function perPage(Paging $paging, string $action, array $query): string
    {
        $html = '<form class="per-page" method="get" action="' . Html::e($action) . '">';
        foreach ($query as $name => $value) {
            $html .= '<input type="hidden" name="' . Html::e($name) . '" value="' . Html::e($value) . '">';
        }
        $html .= '<label>Games per page <select name="per_page">';
        foreach ($paging->offered() as $size) {
            $html .= '<option value="' . $size . '"' . ($size === $paging->perPage ? ' selected' : '') . '>' . $size . '</option>';
        }
        return $html . '</select></label> <button type="submit">Show</button></form>';
    }
}
