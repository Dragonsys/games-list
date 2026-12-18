<?php

declare(strict_types=1);

namespace GamesList;

use Closure;
use GamesList\Data\GameStore;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingReader;
use GamesList\Listing\Outcome;

/**
 * The hourly check: reads every listed game, the one read longest ago first.
 *
 * - A game that answers 404 is removed: its admin has opted out.
 * - Any other failure leaves it listed but marked not answering; after the removal period (3 days) of failures it goes.
 * - A good read replaces the stored listing and the time of the last check, and sees to the game's icon (fetched once
 *   and kept; fetched again when its address changes, and rechecked about weekly). A bad icon never fails the check.
 * - A game that goes takes its icon file with it.
 *
 * Each game is settled in its own transaction. Only one run works at a time (a database lock).
 */
final class Checker
{
    /** @param Closure(): int $clock The time in seconds; given by the tests. */
    public function __construct(
        private readonly GameStore $store,
        private readonly ListingReader $reader,
        private readonly Icons $icons,
        private readonly Closure $clock,
        private readonly int $removeAfter,
    ) {
    }

    /**
     * @param int|null $budget Seconds after which no new read is started; the games left are read first next time.
     * @return CheckSummary|null Null when another run holds the lock.
     */
    public function run(?int $budget = null): ?CheckSummary
    {
        if (!$this->store->lockChecks()) {
            return null;
        }
        try {
            return $this->work($budget);
        } finally {
            $this->store->unlockChecks();
        }
    }

    private function work(?int $budget): CheckSummary
    {
        $summary = new CheckSummary();
        $started = ($this->clock)();
        $games = $this->store->oldestFirst();
        foreach ($games as $index => $game) {
            if ($budget !== null && ($this->clock)() - $started >= $budget) {
                $summary->left = count($games) - $index;
                break;
            }
            $summary->checked++;
            $result = $this->reader->read($game->url);
            $icon = $result->outcome === Outcome::Listed && $result->listing !== null
                ? $this->icons->sync($game->url, $result->listing['icon'] ?? null, $game->icon, ($this->clock)())
                : null;
            $this->store->transaction(function () use ($game, $result, $summary, $icon): void {
                // The game may have been removed (its admin left) while it was being read.
                $current = $this->store->find($game->url, true);
                if ($current === null) {
                    $this->icons->remove($game->url);
                    return;
                }
                $now = ($this->clock)();
                if ($result->outcome === Outcome::Listed && $result->listing !== null) {
                    $this->store->save($result->listing, $now);
                    $this->store->setIcon($game->url, $icon);
                    $summary->updated++;
                } elseif ($result->outcome === Outcome::Gone) {
                    $this->remove($game->url);
                    $summary->removed++;
                    $summary->notes[] = "{$game->url}: removed (opted out, the listing file answers 404)";
                } elseif ($current->firstFailedAt !== null && $now - $current->firstFailedAt >= $this->removeAfter) {
                    $this->remove($game->url);
                    $summary->removed++;
                    $summary->notes[] = "{$game->url}: removed (failing since " . Time::iso($current->firstFailedAt) . "): {$result->reason}";
                } else {
                    $this->store->markFailure($game->url, $result->reason, $now);
                    $summary->notAnswering++;
                    $summary->notes[] = "{$game->url}: not answering: {$result->reason}";
                }
            });
        }
        return $summary;
    }

    private function remove(string $url): void
    {
        $this->store->delete($url);
        $this->icons->remove($url);
    }
}
