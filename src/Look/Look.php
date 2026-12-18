<?php

declare(strict_types=1);

namespace GamesList\Look;

/** How a view looks: what its folder (and the folders it falls back to) give. The plain look has nothing. */
final class Look
{
    /**
     * @param list<array{key: string, label: string}>|null $columns
     * @param list<string> $styles Stylesheet addresses, in the order they load (after the list's own).
     */
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $intro = null,
        public readonly ?array $columns = null,
        public readonly array $styles = [],
        public readonly ?string $header = null,
        public readonly ?string $icon = null,
    ) {
    }
}
