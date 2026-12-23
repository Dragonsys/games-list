<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Data\Filter;

/** The filter form: a plain GET form, so it works without script. */
final class FilterBar
{
    /**
     * @param array{engines: array<string, string>, games: list<array{engine: string, key: string, name: string}>, languages: list<string>} $facets
     * @param string $action The page the form sends to (the view's own address).
     * @param bool $byEngine Show the engine choice (not in an engine's own view).
     * @param bool $byGame Show the game choice (not in a game's own view).
     * @param int|null $perPage The page size to keep when the filters are sent (null when it is the default). A new filter starts at page 1.
     */
    public static function render(string $action, Filter $filter, array $facets, bool $byEngine, bool $byGame, ?int $perPage = null): string
    {
        $html = '<form class="filters" method="get" action="' . Html::e($action) . '">';
        if ($byEngine) {
            $options = [];
            foreach ($facets['engines'] as $key => $name) {
                $options[$key] = $name;
            }
            $html .= self::select('engine', 'Engine', $options, $filter->engine);
        }
        if ($byGame) {
            $options = [];
            foreach ($facets['games'] as $game) {
                if ($filter->engine === null || $filter->engine === $game['engine']) {
                    $options[$game['key']] ??= $game['name'] . ($filter->engine === null ? ' (' . ($facets['engines'][$game['engine']] ?? $game['engine']) . ')' : '');
                }
            }
            $html .= self::select('game', 'Game', $options, $filter->game);
        }
        $languages = [];
        foreach ($facets['languages'] as $language) {
            $languages[$language] = $language;
        }
        $html .= self::select('language', 'Language', $languages, $filter->language);
        $html .= '<label class="check"><input type="checkbox" name="open" value="1"' . ($filter->open ? ' checked' : '') . '> Sign-up open</label>';
        if ($perPage !== null) {
            $html .= '<input type="hidden" name="per_page" value="' . $perPage . '">';
        }
        return $html . ' <button type="submit">Filter</button> <a class="reset" href="' . Html::e($action) . '">Reset</a></form>';
    }

    /** @param array<string, string> $options */
    private static function select(string $name, string $label, array $options, ?string $selected): string
    {
        $html = '<label>' . Html::e($label) . ' <select name="' . $name . '"><option value="">Any</option>';
        foreach ($options as $value => $text) {
            $html .= '<option value="' . Html::e((string) $value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . Html::e($text) . '</option>';
        }
        return $html . '</select></label> ';
    }
}
