<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Data\Filter;
use GamesList\Data\GameStore;
use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Look\Look;
use GamesList\Look\Looks;
use GamesList\Time;

/** The pages that show the list: everything, one engine, one game of an engine, and the JSON feed. */
final class ListController
{
    public function __construct(private readonly GameStore $store, private readonly Looks $looks)
    {
    }

    /** `/`, `/<engine>` and `/<engine>/<game>`; null when the engine or game has neither games nor a look. */
    public function show(Request $request, ?string $engine, ?string $game): ?Response
    {
        $facets = $this->store->facets();
        if ($engine !== null && !$this->known($facets, $engine, $game)) {
            return null;
        }
        $filter = Filter::fromQuery($request->query, $engine, $game);
        $games = $this->store->search($filter);
        $look = $engine === null ? new Look() : $this->looks->resolve($engine, $game);

        $heading = $look->title ?? $this->name($facets, $engine, $game);
        $action = $engine === null ? '/' : '/' . $engine . ($game === null ? '' : '/' . $game);
        $body = '';
        $intro = $look->intro ?? ($engine === null
            ? 'Running games built on the Dragonsys engines. Each entry is read from the game\'s own listing about once an hour.'
            : null);
        if ($intro !== null) {
            $body .= '<p class="intro">' . Html::e($intro) . '</p>' . "\n";
        }
        $body .= FilterBar::render($action, $filter, $facets, $engine === null, $game === null) . "\n";
        $body .= '<p class="count">' . (count($games) === 1 ? '1 game' : count($games) . ' games') . '</p>' . "\n";
        $body .= $games === []
            ? '<p class="empty">No game matches. ' . ($filter->toQuery() === [] ? 'Game admins can <a href="/join">add a game</a>.' : 'Try fewer filters.') . '</p>'
            : GameTable::render($games, $look->columns);
        $body .= "\n" . '<p class="admins">Run a game? <a href="/join">Add it to the list</a> or <a href="/leave">remove it</a>.</p>';
        return Response::html(Layout::page($heading, $body, $look));
    }

    /** `/games.json`: the whole list, narrowed by the same filters as the pages. */
    public function feed(Request $request): Response
    {
        $entries = [];
        foreach ($this->store->search(Filter::fromQuery($request->query)) as $game) {
            // Each entry is one JSON object; the list around them is the only JSON array.
            $extra = ['checked_at' => Time::iso($game->checkedAt), 'answering' => $game->answering()];
            $local = $game->iconPath();
            if ($local !== null) {
                $extra['icon_local'] = $local;   // the list's own copy of the icon; `icon` stays the game's address
            }
            $entries[] = json_encode($game->listing + $extra, GameStore::JSON);
        }
        $json = '{"format":1,"games":[' . implode(',', $entries) . ']}';
        return (new Response(200, $json . "\n", [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'public, max-age=60',
        ]))->withHeader('Access-Control-Allow-Origin', '*'); // NOSONAR php:S5122 the feed is public data, read without cookies or sign-in, so any site may read it
    }

    /** @param array{engines: array<string, string>, games: list<array{engine: string, key: string, name: string}>, languages: list<string>} $facets */
    private function known(array $facets, string $engine, ?string $game): bool
    {
        if ($game === null) {
            return isset($facets['engines'][$engine]) || $this->looks->has($engine);
        }
        foreach ($facets['games'] as $listed) {
            if ($listed['engine'] === $engine && $listed['key'] === $game) {
                return true;
            }
        }
        return $this->looks->has($engine, $game);
    }

    /** @param array{engines: array<string, string>, games: list<array{engine: string, key: string, name: string}>, languages: list<string>} $facets */
    private function name(array $facets, ?string $engine, ?string $game): string
    {
        if ($engine === null) {
            return 'Complete Games List';
        }
        foreach ($game === null ? [] : $facets['games'] as $listed) {
            if ($listed['engine'] === $engine && $listed['key'] === $game) {
                return $listed['name'];
            }
        }
        return $game ?? ($facets['engines'][$engine] ?? $engine);
    }
}
