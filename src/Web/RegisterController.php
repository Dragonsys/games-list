<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Listing\ListingProblem;
use GamesList\Listing\Outcome;

/**
 * A game's own calls: `POST /register` puts the game on the list when its admin turns the listing on, and
 * `POST /unregister` takes it off when the admin turns the listing off. Both answer JSON, use no cookie and no token
 * (a server calls them), and count against the same rate limit as `/join`. Nothing here trusts the caller: the list reads
 * the game's own listing at once, and only what that says is stored. A game that still publishes its listing cannot be
 * taken off.
 */
final class RegisterController
{
    public function __construct(private readonly Intake $intake)
    {
    }

    /** `POST /register`, `url=<game address>`: adds the game, or refreshes its entry when it is listed already. */
    public function register(Request $request): Response
    {
        try {
            [, $result] = $this->intake->fetch($request->ip, $request->field('url') ?? '');
        } catch (RateLimited) {
            return self::error('Too many requests: this address has asked the list to read too many games for now. Try again in a few minutes.', 429);
        } catch (ListingProblem $problem) {
            return self::error($problem->getMessage(), 400);
        }
        if ($result->outcome === Outcome::Gone) {
            return self::error('The game answers 404 for its listing file, so its listing is off. Turn the listing on in the game and try again.', 404);
        }
        if ($result->outcome !== Outcome::Listed || $result->listing === null) {
            return self::error($result->reason, $result->unreachable ? 502 : 422);
        }
        $saved = $this->intake->save($result->listing);
        if ($saved === Saved::Full) {
            return self::error('The list is full: it holds as many games as it is set to take.', 503);
        }
        return Response::json(['ok' => true, 'status' => $saved === Saved::Added ? 'added' : 'updated', 'name' => $result->listing['name']], $saved === Saved::Added ? 201 : 200);
    }

    /**
     * `POST /unregister`, `url=<game address>`: removes the game only when its listing file answers 404. A game that
     * still publishes its listing stays (and its entry is refreshed); so does a game that cannot be read.
     */
    public function unregister(Request $request): Response
    {
        try {
            $address = $this->intake->address($request->ip, $request->field('url') ?? '');
        } catch (RateLimited) {
            return self::error('Too many requests: this address has asked the list to read too many games for now. Try again in a few minutes.', 429);
        } catch (ListingProblem $problem) {
            return self::error($problem->getMessage(), 400);
        }
        if (!$this->intake->isListed($address)) {
            return Response::json(['ok' => true, 'status' => 'not-listed'], 200);
        }
        $result = $this->intake->read($address);
        if ($result->outcome === Outcome::Gone) {
            $this->intake->remove($address);
            return Response::json(['ok' => true, 'status' => 'removed'], 200);
        }
        if ($result->outcome === Outcome::Listed && $result->listing !== null) {
            $this->intake->save($result->listing);
            return Response::json(['ok' => true, 'status' => 'still-listed'], 200);
        }
        return self::error($result->reason . ' The game stays on the list.', 502);
    }

    private static function error(string $reason, int $status): Response
    {
        return Response::json(['ok' => false, 'error' => $reason], $status);
    }
}
