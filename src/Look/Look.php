<?php

declare(strict_types=1);

namespace GamesList\Look;

/** How a view looks: what its folder (and the folders it falls back to) give. The plain look has nothing. */
final class Look
{
    /**
     * @param list<array{key: string, label: string}>|null $columns
     * @param list<string> $styles Stylesheet addresses, in the order they load (after the list's own).
     * @param ?string $logo A logo for the top of the page, in place of the site's own (png or webp).
     * @param ?int $logoWidth The logo's width in pixels, when its size could be read.
     * @param ?int $logoHeight The logo's height in pixels, when its size could be read.
     * @param ?bool $showTitle What look.json says about showing the heading, or null when it says nothing (see showsTitle()).
     */
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $intro = null,
        public readonly ?array $columns = null,
        public readonly array $styles = [],
        public readonly ?string $header = null,
        public readonly ?string $icon = null,
        public readonly ?string $logo = null,
        public readonly ?int $logoWidth = null,
        public readonly ?int $logoHeight = null,
        public readonly ?bool $showTitle = null,
    ) {
    }

    /**
     * Whether the view's heading shows. A look that sets `show_title` decides; otherwise the heading shows unless the look
     * has a logo, which already names the view.
     */
    public function showsTitle(): bool
    {
        return $this->showTitle ?? $this->logo === null;
    }
}
