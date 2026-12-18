<?php

declare(strict_types=1);

namespace GamesList\Data;

use GamesList\Listing\ListingValidator;

/** What the list can be narrowed by: engine, game, language and open sign-up. A value that is not valid is ignored. */
final class Filter
{
    public function __construct(
        public readonly ?string $engine = null,
        public readonly ?string $game = null,
        public readonly ?string $language = null,
        public readonly bool $open = false,
    ) {
    }

    /**
     * `engine` and `game` given in the path (a view) win over the query.
     *
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query, ?string $engine = null, ?string $game = null): self
    {
        $language = self::text($query, 'language');
        $language = $language === null ? null : strtolower(explode('-', $language)[0]);
        return new self(
            $engine ?? self::key($query, 'engine'),
            $game ?? self::key($query, 'game'),
            $language !== null && preg_match('/^[a-z]{2,8}$/D', $language) === 1 ? $language : null,
            in_array(self::text($query, 'open'), ['1', 'true', 'yes', 'on'], true),
        );
    }

    /**
     * The filter as query parameters, for the feed and the links.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'engine' => $this->engine,
            'game' => $this->game,
            'language' => $this->language,
            'open' => $this->open ? '1' : null,
        ], static fn(?string $v): bool => $v !== null);
    }

    /** @param array<array-key, mixed> $query */
    private static function text(array $query, string $name): ?string
    {
        $value = $query[$name] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @param array<array-key, mixed> $query */
    private static function key(array $query, string $name): ?string
    {
        $value = self::text($query, $name);
        return $value !== null && preg_match(ListingValidator::KEY_PATTERN, $value) === 1 ? $value : null;
    }
}
