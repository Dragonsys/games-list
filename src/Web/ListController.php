<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Data\Filter;
use GamesList\Data\GameStore;
use GamesList\Data\Paging;
use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Look\Look;
use GamesList\Look\Looks;
use GamesList\Time;

/**
 * The pages that show the list: everything, one engine, one game of an engine, and the JSON feed. The pages show it a page
 * at a time (`page` and `per_page` in the query); the feed is always the whole list.
 */
final class ListController
{
    /** @param int $perPage How many games a page holds unless the visitor chooses another size (see Paging).
     * @param HomeText $home The heading and introduction of the page that lists everything. */
    public function __construct(private readonly GameStore $store, private readonly Looks $looks, private readonly int $perPage = Paging::DEFAULT_PER_PAGE, private readonly HomeText $home = new HomeText())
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
        $paging = Paging::fromQuery($request->query, $this->perPage)->withTotal($this->store->countMatching($filter));
        $games = $this->store->searchPage($filter, $paging->perPage, $paging->offset());
        $look = $engine === null ? new Look() : $this->looks->resolve($engine, $game);

        $heading = $look->title ?? $this->name($facets, $engine, $game);
        $action = $engine === null ? '/' : '/' . $engine . ($game === null ? '' : '/' . $game);
        $body = '';
        $intro = $look->intro ?? ($engine === null && $this->home->showIntro
            ? $this->home->intro
            : null);
        if ($intro !== null) {
            $body .= '<p class="intro">' . Html::e($intro) . '</p>' . "\n";
        }
        // The filters the address does not already hold, which the page links and the page-size form carry along.
        $carried = $filter->toQuery();
        if ($engine !== null) {
            unset($carried['engine']);
        }
        if ($game !== null) {
            unset($carried['game']);
        }
        $body .= FilterBar::render($action, $filter, $facets, $engine === null, $game === null, $paging->perPage === $paging->default ? null : $paging->perPage) . "\n";
        $body .= '<p class="count">' . ($paging->total === 1 ? '1 game' : $paging->total . ' games') . '</p>' . "\n";
        $body .= $games === []
            ? '<p class="empty">No game matches. ' . ($filter->toQuery() === [] ? 'Game admins can <a href="/join">add a game</a>.' : 'Try fewer filters.') . '</p>'
            : GameTable::render($games, $look->columns) . "\n" . Pager::render($paging, $action, $carried);
        $body .= "\n" . '<p class="admins">Run a game? <a href="/join">Add it to the list</a> or <a href="/leave">remove it</a>.</p>';
        $showHeading = $engine === null ? $this->home->showTitle : $look->showsTitle();
        return Response::html(Layout::page($heading, $body, $look, false, $showHeading));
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
            return $this->home->title;
        }
        foreach ($game === null ? [] : $facets['games'] as $listed) {
            if ($listed['engine'] === $engine && $listed['key'] === $game) {
                return $listed['name'];
            }
        }
        return $game ?? ($facets['engines'][$engine] ?? $engine);
    }
}
