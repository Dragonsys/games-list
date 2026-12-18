<?php

declare(strict_types=1);

namespace GamesList\Icon;

/**
 * What the list knows about a game's icon, as kept in the games table: the address it came from, the validators the
 * server sent (for a conditional request), the hash of the stored file, and when the icon was last fetched or checked.
 * `hash` is null when no icon is stored (the fetch failed; `error` says why).
 */
final class IconState
{
    public function __construct(
        public readonly string $src,
        public readonly ?string $etag,
        public readonly ?string $modified,
        public readonly ?string $hash,
        public readonly int $checkedAt,
        public readonly ?string $error,
    ) {
    }

    public function stored(): bool
    {
        return $this->hash !== null;
    }
}
