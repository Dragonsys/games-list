<?php

declare(strict_types=1);

namespace GamesList\Web;

use Closure;
use GamesList\Data\GameStore;
use GamesList\Data\RateLimiter;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingProblem;
use GamesList\Listing\ListingReader;
use GamesList\Listing\ReadResult;
use GamesList\Listing\ListingValidator;

/**
 * What the admin's pages (`/join`, `/leave`) and the game's own calls (`/register`, `/unregister`) share: counting a read
 * against the client's limit, reading a game at once, putting its listing on the list (with its icon), and taking a game off.
 *
 * @phpstan-import-type Listing from ListingValidator
 */
final class Intake
{
    /** @param Closure(): int $clock */
    public function __construct(
        private readonly GameStore $store,
        private readonly ListingReader $reader,
        private readonly Icons $icons,
        private readonly RateLimiter $limiter,
        private readonly Closure $clock,
        private readonly int $maxGames,
    ) {
    }

    /**
     * Counts one use for the client and normalises the address.
     *
     * @throws RateLimited when the client has used up its reads
     * @throws ListingProblem when the list will not read the address
     */
    public function address(string $ip, string $url): string
    {
        if (!$this->limiter->allow($ip, ($this->clock)())) {
            throw new RateLimited();
        }
        return $this->reader->address($url);
    }

    /**
     * Counts one use, normalises the address and reads the game at once.
     *
     * @return array{0: string, 1: ReadResult} The normalised address and what the read came to.
     * @throws RateLimited
     * @throws ListingProblem
     */
    public function fetch(string $ip, string $url): array
    {
        $address = $this->address($ip, $url);
        return [$address, $this->reader->read($address)];
    }

    /** Reads a game that is already counted and normalised. */
    public function read(string $address): ReadResult
    {
        return $this->reader->read($address);
    }

    /**
     * Adds the game, or refreshes its entry (new listing, no failures) when it is listed already. The icon is fetched
     * here, once, and never holds this up: a failed icon only leaves the game without one.
     *
     * @param Listing $listing
     */
    public function save(array $listing): Saved
    {
        $existing = $this->store->find($listing['url']);
        if ($existing === null && $this->store->count() >= $this->maxGames) {
            return Saved::Full;
        }
        $now = ($this->clock)();
        $icon = $this->icons->sync($listing['url'], $listing['icon'] ?? null, $existing?->icon, $now);
        $this->store->save($listing, $now);
        $this->store->setIcon($listing['url'], $icon);
        return $existing === null ? Saved::Added : Saved::Updated;
    }

    /** Takes the game and its stored icon off the list. */
    public function remove(string $address): void
    {
        $this->store->delete($address);
        $this->icons->remove($address);
    }

    public function isListed(string $address): bool
    {
        return $this->store->find($address) !== null;
    }
}
