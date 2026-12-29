<?php

declare(strict_types=1);

namespace GamesList;

/**
 * The names of the list's tables: the `db.prefix` setting in front of each base name. A table name cannot be a bound
 * parameter, so this is the one place names are built, and only from a prefix that has passed the check below.
 */
final class Tables
{
    /** What the prefix is when the setting does not say, so the list can share a database with other software. */
    public const string DEFAULT_PREFIX = 'gl_';

    /** The base names, without the prefix. */
    public const string GAMES = 'games';
    public const string RATE_LIMITS = 'rate_limits';

    /** A table name is at most 64 characters, and the longest base name is 11. */
    private const int MAX_PREFIX = 32;

    public readonly string $prefix;

    /** @throws \InvalidArgumentException when the prefix is anything but letters, digits and underscores (it may be empty) */
    public function __construct(string $prefix)
    {
        if (strlen($prefix) > self::MAX_PREFIX || preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) {
            throw new \InvalidArgumentException(
                'The setting db.prefix may only have letters, digits and underscores, up to ' . self::MAX_PREFIX . ' of them.',
            );
        }
        $this->prefix = $prefix;
    }

    public static function fromConfig(Config $config): self
    {
        return new self($config->string('db.prefix'));
    }

    public function games(): string
    {
        return $this->prefix . self::GAMES;
    }

    public function rateLimits(): string
    {
        return $this->prefix . self::RATE_LIMITS;
    }

    /**
     * Every table of the list: its base name, which an earlier version used without a prefix, and its name now.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return [self::GAMES => $this->games(), self::RATE_LIMITS => $this->rateLimits()];
    }
}
