<?php

declare(strict_types=1);

namespace GamesList\Data;

use GamesList\Listing\ListingValidator;

/**
 * A listed game: its listing as last read, and what the list knows about reading it.
 *
 * @phpstan-import-type Listing from ListingValidator
 */
final class StoredGame
{
    /** @param Listing $listing */
    public function __construct(
        public readonly int $id,
        public readonly string $url,
        public readonly array $listing,
        public readonly int $joinedAt,
        public readonly int $checkedAt,
        public readonly int $attemptedAt,
        public readonly ?int $firstFailedAt,
        public readonly ?string $lastError,
    ) {
    }

    /** @param array<array-key, mixed> $row */
    public static function fromRow(array $row): self
    {
        /** @var Listing $listing */
        $listing = json_decode(Row::string($row, 'listing'), true, 16, JSON_THROW_ON_ERROR);
        return new self(
            Row::int($row, 'id'),
            Row::string($row, 'url'),
            $listing,
            Row::int($row, 'joined_at'),
            Row::int($row, 'checked_at'),
            Row::int($row, 'attempted_at'),
            Row::intOrNull($row, 'first_failed_at'),
            Row::stringOrNull($row, 'last_error'),
        );
    }

    /** False while the last reads have failed. */
    public function answering(): bool
    {
        return $this->firstFailedAt === null;
    }
}
