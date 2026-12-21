<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Data\StoredGame;
use GamesList\Look\Looks;
use GamesList\Time;

/**
 * The games as a table, one row for each game, with the fields side by side. A look's `columns` choose and name the
 * columns. The description is not a column of its own: it sits under the game's name, in the name column, and the
 * look's `description` only says whether it shows. A game's icon, when the list holds one, comes before its name. A
 * game that does not answer has a marked row and a badge.
 */
final class GameTable
{
    private const array LABELS = [
        'name' => 'Game', 'description' => 'About', 'game' => 'Engine and game', 'signup' => 'Sign-up', 'players' => 'Players',
        'round' => 'Round', 'language' => 'Language', 'checked' => 'Last checked', 'extra' => 'Details',
    ];

    /**
     * @param list<StoredGame> $games
     * @param list<array{key: string, label: string}>|null $columns The look's columns; every field when null.
     */
    public static function render(array $games, ?array $columns): string
    {
        $fields = [];
        foreach ($columns ?? array_map(static fn(string $key): array => ['key' => $key, 'label' => self::LABELS[$key]], Looks::COLUMNS) as $column) {
            $fields[$column['key']] = $column['label'];
        }
        // The name column is there when the look shows the name or the description (which sits under it).
        $columnKeys = array_diff_key($fields, ['description' => true]);
        if (isset($fields['description']) && !isset($columnKeys['name'])) {
            $columnKeys = ['name' => self::LABELS['name']] + $columnKeys;
        }
        $html = '<div class="table-wrap" role="region" aria-label="Games" tabindex="0"><table class="games"><thead><tr>';
        foreach ($columnKeys as $key => $label) {
            $html .= '<th scope="col" class="col-' . $key . '">' . Html::e($label) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($games as $game) {
            $html .= '<tr' . ($game->answering() ? '' : ' class="not-answering"') . '>';
            $first = true;
            foreach (array_keys($columnKeys) as $key) {
                $cell = self::cell($key, $game, isset($fields['name']), isset($fields['description']));
                if ($first && !isset($columnKeys['name'])) {
                    $cell = trim(self::badge($game)) . ' ' . $cell;
                }
                $first = false;
                $html .= '<td class="col-' . $key . '">' . $cell . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private static function cell(string $key, StoredGame $game, bool $showName, bool $showDescription): string
    {
        $listing = $game->listing;
        return match ($key) {
            'name' => self::name($game, $showName, $showDescription),
            'game' => self::engineAndGame($game),
            'signup' => $listing['signup_open'] ? '<span class="pill pill-open">Open</span>' : '<span class="pill pill-closed">Closed</span>',
            'players' => self::players($game),
            'round' => isset($listing['round']) ? self::round($listing['round']) : '<span class="none">-</span>',
            'language' => Html::e($listing['language']),
            'checked' => self::time($game->checkedAt),
            'extra' => self::extra($game),
            default => '',
        };
    }

    private static function name(StoredGame $game, bool $showName, bool $showDescription): string
    {
        $html = '';
        $icon = $game->iconPath();
        if ($showName && $icon !== null) {
            $html .= '<img class="game-icon" src="' . Html::e($icon) . '" width="24" height="24" alt=""> ';
        }
        if ($showName) {
            $html .= '<a class="game-link" href="' . Html::e($game->listing['url']) . '" rel="noopener nofollow ugc">' . Html::e($game->listing['name']) . '</a>';
        }
        $html .= self::badge($game);
        if ($showDescription) {
            $html .= '<p class="description">' . Html::e($game->listing['description']) . '</p>';
        }
        return $html;
    }

    private static function badge(StoredGame $game): string
    {
        if ($game->answering()) {
            return '';
        }
        $since = $game->firstFailedAt === null ? '' : ' since ' . Time::display($game->firstFailedAt);
        return ' <span class="badge">Not answering' . Html::e($since) . '</span>';
    }

    private static function engineAndGame(StoredGame $game): string
    {
        $engine = $game->listing['engine'];
        $html = '<a class="engine" href="/' . Html::e($engine['key']) . '">' . Html::e($engine['name']) . '</a>';
        if (isset($game->listing['game'])) {
            $variant = $game->listing['game'];
            $html .= ' <a class="variant" href="/' . Html::e($engine['key']) . '/' . Html::e($variant['key']) . '">' . Html::e($variant['name']) . '</a>';
        }
        return $html . ' <small class="version">' . Html::e($engine['version']) . '</small>';
    }

    private static function players(StoredGame $game): string
    {
        $players = $game->listing['players'];
        $active = $game->listing['active_players'];
        if ($players === null && $active === null) {
            return '<span class="hidden-counts">hidden</span>';
        }
        if ($active === null) {
            return (string) $players;
        }
        if ($players === null) {
            return $active . ' active';
        }
        return $players . ' (' . $active . ' active)';
    }

    /**
     * The round's name, then its start and its end, each on a line of its own.
     *
     * @param array{name?: string, starts_at: string|null, ends_at: string|null} $round
     */
    private static function round(array $round): string
    {
        $html = isset($round['name']) ? '<span class="round-name">' . Html::e($round['name']) . '</span>' : '';
        foreach (['starts_at' => 'starts', 'ends_at' => 'ends'] as $field => $word) {
            $time = $round[$field] === null ? null : Time::parse($round[$field]);
            if ($time !== null) {
                $html .= '<span class="round-' . $word . '">' . $word . ' ' . self::time($time) . '</span>';
            }
        }
        return $html === '' ? '<span class="none">-</span>' : $html;
    }

    private static function extra(StoredGame $game): string
    {
        $extra = $game->listing['extra'] ?? [];
        if ($extra === []) {
            return '<span class="none">-</span>';
        }
        $html = '<dl class="extra">';
        foreach ($extra as $name => $value) {
            $html .= '<div><dt>' . Html::e((string) $name) . '</dt> <dd>' . Html::e($value) . '</dd></div>';
        }
        return $html . '</dl>';
    }

    /** A short time, `2026-12-29 17:09 UTC`, that wraps between the date and the clock when the column is narrow. */
    private static function time(int $time): string
    {
        return '<time datetime="' . Time::iso($time) . '"><span class="nowrap">' . gmdate('Y-m-d', $time) . '</span> <span class="nowrap">'
            . gmdate('H:i', $time) . '&nbsp;UTC</span></time>';
    }
}
