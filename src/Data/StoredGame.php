<?php

declare(strict_types=1);

namespace GamesList\Data;

use GamesList\Icon\IconState;
use GamesList\Icon\IconStore;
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
        public readonly ?IconState $icon = null,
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
            self::icon($row),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function icon(array $row): ?IconState
    {
        $src = Row::stringOrNull($row, 'icon_src');
        return $src === null ? null : new IconState(
            $src,
            Row::stringOrNull($row, 'icon_etag'),
            Row::stringOrNull($row, 'icon_modified'),
            Row::stringOrNull($row, 'icon_hash'),
            Row::intOrNull($row, 'icon_checked_at') ?? 0,
            Row::stringOrNull($row, 'icon_error'),
        );
    }

    /** The address of the stored icon on this list (`/icon/<name>.png?v=<8 hex>`), or null when the game has none. */
    public function iconPath(): ?string
    {
        return $this->icon === null || $this->icon->hash === null
            ? null
            : '/icon/' . IconStore::name($this->url) . '.png?v=' . substr($this->icon->hash, 0, 8);
    }

    /** False while the last reads have failed. */
    public function answering(): bool
    {
        return $this->firstFailedAt === null;
    }
}
