<?php

declare(strict_types=1);

namespace GamesList\Web;

use Closure;
use GamesList\Data\GameStore;
use GamesList\Data\RateLimiter;
use GamesList\Data\StoredGame;
use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingProblem;
use GamesList\Listing\ListingReader;
use GamesList\Listing\Outcome;
use GamesList\Look\Look;
use GamesList\Look\Looks;

/** Joining and leaving: the admin's two pages. Both read the game's listing at once, so both are rate limited. */
final class JoinController
{
    private const string PROTOCOL = 'https://github.com/Dragonsys/realmforge/blob/dev/docs/GAME_LIST.md';

    /** @param Closure(): int $clock */
    public function __construct(
        private readonly GameStore $store,
        private readonly ListingReader $reader,
        private readonly Icons $icons,
        private readonly Looks $looks,
        private readonly RateLimiter $limiter,
        private readonly Closure $clock,
        private readonly int $maxGames,
    ) {
    }

    /** `/join`: GET reads the listing and offers the entry; POST adds it. */
    public function join(Request $request): Response
    {
        if ($request->method === 'POST') {
            return $this->add($request);
        }
        $url = trim($request->param('url') ?? '');
        if ($url === '') {
            return $this->form('Add a game', '/join', 'Give the address of your game, as the game\'s admin page shows it. The list reads the game\'s listing file and shows you the entry before it adds anything.');
        }
        $read = $this->read($request, $url, 'add');
        if ($read instanceof Response) {
            return $read;
        }
        [$address, $result] = $read;
        if ($result->outcome !== Outcome::Listed || $result->listing === null) {
            return $this->problem($address, $result->outcome, $result->reason, 'add');
        }
        $game = new StoredGame(0, $address, $result->listing, ($this->clock)(), ($this->clock)(), ($this->clock)(), null, null);
        $look = $this->looks->resolve($game->listing['engine']['key'], $game->listing['game']['key'] ?? null);
        $csrf = Csrf::token($request);
        $already = $this->store->find($address) !== null;
        $body = '<p>This is the entry as players will see it.' . ($already ? ' The game is already on the list; adding it again refreshes the entry.' : '') . '</p>' . "\n"
            . GameTable::render([$game], $look->columns) . "\n"
            . '<form class="join" method="post" action="/join">'
            . '<input type="hidden" name="url" value="' . Html::e($address) . '">'
            . '<input type="hidden" name="csrf" value="' . $csrf['token'] . '">'
            . '<button type="submit">Add this game</button> <a href="/join">Cancel</a></form>';
        $response = Response::html(Layout::page('Add this game?', $body, $look, true));
        return $csrf['isNew'] ? $response->withCookie(Csrf::cookie($csrf['token'], $request->secure)) : $response;
    }

    /** `/leave`: reads at once, and removes the game when its listing file is gone. */
    public function leave(Request $request): Response
    {
        $url = trim($request->param('url') ?? '');
        if ($url === '') {
            return $this->form('Remove a game', '/leave', 'First turn the listing off in your game, so the listing file answers 404. Then give the game\'s address here and the list checks at once and removes it.');
        }
        $read = $this->read($request, $url, 'leave');
        if ($read instanceof Response) {
            return $read;
        }
        [$address, $result] = $read;
        $listed = $this->store->find($address) !== null;
        if ($result->outcome === Outcome::Gone) {
            $this->store->delete($address);
            $this->icons->remove($address);
            $message = $listed ? 'The game is no longer opted in, so it has been removed from the list.' : 'The game is not opted in, and it is not on the list.';
            return $this->message('Removed', '<p>' . Html::e($message) . '</p>', 200);
        }
        if ($result->outcome === Outcome::Listed) {
            return $this->message('Still opted in', '<p>The game still publishes its listing, so it stays on the list. Turn the listing off in the game\'s admin page, then '
                . '<a href="' . Html::e('/leave?url=' . rawurlencode($address)) . '">check again</a>.</p>', 200);
        }
        return $this->problem($address, $result->outcome, $result->reason . ($listed ? ' The game stays on the list, marked as not answering, and is removed after 3 days of failures.' : ''), 'leave');
    }

    private function add(Request $request): Response
    {
        if (!Csrf::valid($request)) {
            return $this->message('The form has expired', '<p>The form could not be checked. Go back to <a href="/join">the join page</a> and start again.</p>', 403);
        }
        $read = $this->read($request, trim($request->field('url') ?? ''), 'add');
        if ($read instanceof Response) {
            return $read;
        }
        [$address, $result] = $read;
        if ($result->outcome !== Outcome::Listed || $result->listing === null) {
            return $this->problem($address, $result->outcome, $result->reason, 'add');
        }
        $existing = $this->store->find($address);
        if ($existing === null && $this->store->count() >= $this->maxGames) {
            return $this->message('The list is full', '<p>The list holds as many games as it is set to take. Try again later.</p>', 503);
        }
        // The icon is fetched here, once, and never holds the join up: a failed icon only leaves the game without one.
        $now = ($this->clock)();
        $icon = $this->icons->sync($result->listing['url'], $result->listing['icon'] ?? null, $existing?->icon, $now);
        $this->store->save($result->listing, $now);
        $this->store->setIcon($result->listing['url'], $icon);
        $engine = $result->listing['engine']['key'];
        return $this->message('Game added', '<p>' . Html::e($result->listing['name']) . ' is on the list. Its listing is read again about once an hour; to take the game off, turn the listing off in the game and use <a href="/leave">Remove a game</a>.</p>'
            . '<p><a href="/' . Html::e($engine) . '">See it in the ' . Html::e($result->listing['engine']['name']) . ' view</a>.</p>', 200);
    }

    /**
     * Counts the use, normalises the address and reads it; a Response when it cannot go on.
     *
     * @return array{0: string, 1: \GamesList\Listing\ReadResult}|Response
     */
    private function read(Request $request, string $url, string $action): array|Response
    {
        if (!$this->limiter->allow($request->ip, ($this->clock)())) {
            return $this->message('Too many requests', '<p>This address has asked the list to read too many games for now. Try again in a few minutes.</p>', 429);
        }
        try {
            $address = $this->reader->address($url);
        } catch (ListingProblem $problem) {
            return $this->problem($url, Outcome::Failed, $problem->getMessage(), $action);
        }
        return [$address, $this->reader->read($address)];
    }

    private function problem(string $address, Outcome $outcome, string $reason, string $action): Response
    {
        $body = '<p>' . Html::e($outcome === Outcome::Gone
            ? 'The game answers 404 for its listing file, so it is not opted in. Turn the listing on in the game\'s admin page and try again.'
            : $reason) . '</p>';
        if ($action === 'add') {
            $body .= '<p>The listing and its fields are described in <a href="' . self::PROTOCOL . '">the protocol</a>. '
                . '<a href="' . Html::e('/join?url=' . rawurlencode($address)) . '">Try again</a>.</p>';
        }
        return $this->message($action === 'add' ? 'The game cannot be added' : 'The game could not be checked', $body, 422);
    }

    private function form(string $heading, string $action, string $text): Response
    {
        $body = '<p>' . Html::e($text) . '</p>' . "\n"
            . '<form class="address" method="get" action="' . $action . '"><label>Game address '
            . '<input type="url" name="url" size="50" placeholder="https://game.example.org" required></label> <button type="submit">Check</button></form>';
        return Response::html(Layout::page($heading, $body, new Look(), true));
    }

    private function message(string $heading, string $body, int $status): Response
    {
        return Response::html(Layout::page($heading, $body, new Look(), true), $status);
    }
}
