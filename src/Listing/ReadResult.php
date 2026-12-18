<?php

declare(strict_types=1);

namespace GamesList\Listing;

/**
 * @phpstan-import-type Listing from ListingValidator
 */
final class ReadResult
{
    /**
     * @param Listing|null $listing
     * @param bool $unreachable A failure of the connection or of the game's server, not of the listing itself.
     */
    private function __construct(
        public readonly Outcome $outcome,
        public readonly ?array $listing,
        public readonly string $reason,
        public readonly bool $unreachable = false,
    ) {
    }

    /** @param Listing $listing */
    public static function listed(array $listing): self
    {
        return new self(Outcome::Listed, $listing, '');
    }

    public static function gone(): self
    {
        return new self(Outcome::Gone, null, 'The listing file answers 404: the game is not opted in.');
    }

    /** The listing is there but cannot be used (wrong type, too big, not JSON, a field that fails). */
    public static function failed(string $reason): self
    {
        return new self(Outcome::Failed, null, $reason);
    }

    /** The game could not be read at all: no address found, no connection, a timeout, or a status other than 200 and 404. */
    public static function unreachable(string $reason): self
    {
        return new self(Outcome::Failed, null, $reason, true);
    }
}
