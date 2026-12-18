<?php

declare(strict_types=1);

namespace GamesList\Listing;

use GamesList\Time;

/**
 * Checks a decoded listing against format 1 and returns it cleaned: only the fields of the format, times written as
 * `2027-01-28T17:09:00Z`, and nothing else (unknown fields are dropped, so the list stores only what the format gives).
 * Anything wrong throws a ListingProblem that names the field.
 *
 * @phpstan-type Listing array{
 *     format: int, url: string, name: string, description: string, language: string,
 *     engine: array{key: string, name: string, version: string},
 *     game?: array{key: string, name: string, family?: string},
 *     signup_open: bool, players: int|null, active_players: int|null,
 *     round?: array{name?: string, starts_at: string|null, ends_at: string|null},
 *     icon?: string, updated_at: string, extra?: array<string, string>
 * }
 */
final class ListingValidator
{
    public const int FORMAT = 1;
    public const int MAX_EXTRA = 8;
    public const int MAX_COUNT = 1000000000;

    /** Names the list itself answers at its top level, or the web server keeps back (folders of the app): an engine with one of these keys would have no page. */
    public const array RESERVED_KEYS = [
        'join', 'leave', 'register', 'unregister', 'privacy', 'look', 'looks', 'assets', 'cron', 'icon', 'public', 'src', 'config', 'scripts', 'database', 'storage', 'tests', 'docs',
    ];

    public const string KEY_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/D';

    /** Control characters (and the characters that turn text around, which could disguise a name) are never allowed. */
    private const string BAD_TEXT = '/[\x00-\x1F\x7F\x{80}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';
    /** The description keeps its line breaks and tabs. */
    private const string BAD_MULTILINE = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{80}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /**
     * @param mixed $data The decoded JSON.
     * @param string $address The normalised address the listing was read from; its `url` must be exactly this.
     * @return Listing
     */
    public function validate(mixed $data, string $address): array
    {
        $root = $this->object($data, 'The listing');
        if (!array_key_exists('format', $root)) {
            throw new ListingProblem('The field "format" is missing.');
        }
        if ($root['format'] !== self::FORMAT) {
            throw new ListingProblem('The listing has a format this list does not know (it reads format ' . self::FORMAT . ').');
        }
        $url = $this->text($root, 'url', '', 1, \GamesList\Net\AddressGuard::MAX_LENGTH);
        if ($url !== $address) {
            throw new ListingProblem("The field \"url\" is {$url}, but the listing was read from {$address}; the two must be the same.");
        }
        $host = (string) parse_url($address, PHP_URL_HOST);

        $listing = [
            'format' => self::FORMAT,
            'url' => $url,
            'name' => $this->text($root, 'name', '', 1, 80),
            'description' => $this->text($root, 'description', '', 1, 500, true),
            'language' => $this->language($root),
            'engine' => $this->engine($root),
        ];
        $game = $this->optionalObject($root, 'game');
        if ($game !== null) {
            $listing['game'] = $this->game($game);
        }
        $listing['signup_open'] = $this->bool($root, 'signup_open');
        [$listing['players'], $listing['active_players']] = $this->counts($root);
        $round = $this->optionalObject($root, 'round');
        if ($round !== null) {
            $listing['round'] = $this->round($round);
        }
        $icon = $this->icon($root, $host);
        if ($icon !== null) {
            $listing['icon'] = $icon;
        }
        $listing['updated_at'] = $this->time($root, 'updated_at', '', false) ?? '';
        $extra = $this->optionalObject($root, 'extra');
        if ($extra !== null) {
            $listing['extra'] = $this->extra($extra);
        }
        return $listing;
    }

    /** @param array<string, mixed> $root */
    private function language(array $root): string
    {
        $language = $this->text($root, 'language', '', 2, 35);
        if (preg_match('/^[A-Za-z]{2,8}(-[A-Za-z0-9]{1,8}){0,6}$/D', $language) !== 1) {
            throw new ListingProblem('The field "language" must be a language tag such as "en" or "de-AT".');
        }
        return $language;
    }

    /**
     * @param array<string, mixed> $root
     * @return array{key: string, name: string, version: string}
     */
    private function engine(array $root): array
    {
        if (!array_key_exists('engine', $root)) {
            throw new ListingProblem('The field "engine" is missing.');
        }
        $engine = $this->object($root['engine'], 'The field "engine"');
        $version = $this->text($engine, 'version', 'engine.', 1, 20);
        if (preg_match('/^\d{1,6}\.\d{1,6}\.\d{1,6}$/D', $version) !== 1) {
            throw new ListingProblem('The field "engine.version" must be MAJOR.MINOR.PATCH, such as 0.5.0.');
        }
        return [
            'key' => $this->key($engine, 'engine.'),
            'name' => $this->text($engine, 'name', 'engine.', 1, 80),
            'version' => $version,
        ];
    }

    /**
     * @param array<string, mixed> $game
     * @return array{key: string, name: string, family?: string}
     */
    private function game(array $game): array
    {
        $out = ['key' => $this->key($game, 'game.'), 'name' => $this->text($game, 'name', 'game.', 1, 80)];
        $family = $this->optionalText($game, 'family', 'game.', 40);
        if ($family !== null) {
            $out['family'] = $family;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $holder
     */
    private function key(array $holder, string $prefix): string
    {
        $key = $this->text($holder, 'key', $prefix, 1, 40);
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new ListingProblem("The field \"{$prefix}key\" must be lower case letters, digits and dashes.");
        }
        if ($prefix === 'engine.' && in_array($key, self::RESERVED_KEYS, true)) {
            throw new ListingProblem("The engine key \"{$key}\" is reserved by the list; pick another.");
        }
        return $key;
    }

    /**
     * @param array<string, mixed> $root
     * @return array{0: int|null, 1: int|null}
     */
    private function counts(array $root): array
    {
        foreach (['players', 'active_players'] as $field) {
            if (!array_key_exists($field, $root)) {
                throw new ListingProblem("The field \"{$field}\" is missing (use null to hide the counts).");
            }
        }
        $players = $root['players'];
        $active = $root['active_players'];
        if ($players === null) {
            if ($active !== null) {
                throw new ListingProblem('The field "active_players" must be null when "players" is null (the counts are hidden together).');
            }
            return [null, null];
        }
        $players = $this->count($players, 'players');
        if ($active === null) {
            throw new ListingProblem('The field "active_players" must be a number unless "players" is null.');
        }
        $active = $this->count($active, 'active_players');
        if ($active > $players) {
            throw new ListingProblem('The field "active_players" is more than "players".');
        }
        return [$players, $active];
    }

    private function count(mixed $value, string $field): int
    {
        if (!is_int($value) || $value < 0 || $value > self::MAX_COUNT) {
            throw new ListingProblem("The field \"{$field}\" must be a whole number from 0 to " . self::MAX_COUNT . ' (or null).');
        }
        return $value;
    }

    /**
     * @param array<string, mixed> $round
     * @return array{name?: string, starts_at: string|null, ends_at: string|null}
     */
    private function round(array $round): array
    {
        $out = [];
        $name = $this->optionalText($round, 'name', 'round.', 80);
        if ($name !== null) {
            $out['name'] = $name;
        }
        $out['starts_at'] = $this->time($round, 'starts_at', 'round.', true);
        $out['ends_at'] = $this->time($round, 'ends_at', 'round.', true);
        return $out;
    }

    /** @param array<string, mixed> $root */
    private function icon(array $root, string $host): ?string
    {
        $icon = $this->optionalText($root, 'icon', '', \GamesList\Net\AddressGuard::MAX_LENGTH);
        if ($icon === null) {
            return null;
        }
        $parts = parse_url($icon);
        $ok = $parts !== false && stripos($icon, 'https://') === 0 && ($parts['host'] ?? '') !== ''
            && strtolower($parts['host']) === $host && !isset($parts['user']) && !isset($parts['pass'])
            && (!isset($parts['port']) || $parts['port'] === 443) && preg_match('/[\s\\\\]/', $icon) !== 1;
        if (!$ok) {
            throw new ListingProblem('The field "icon" must be a full https address on the game\'s own host.');
        }
        return $icon;
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, string>
     */
    private function extra(array $extra): array
    {
        if (count($extra) > self::MAX_EXTRA) {
            throw new ListingProblem('The field "extra" has more than ' . self::MAX_EXTRA . ' facts.');
        }
        $out = [];
        foreach ($extra as $name => $value) {
            $name = (string) $name;
            $length = mb_strlen($name, 'UTF-8');
            if ($length < 1 || $length > 32 || preg_match(self::BAD_TEXT, $name) === 1) {
                throw new ListingProblem('A name in "extra" must be 1 to 32 characters of plain text.');
            }
            if (!is_string($value) || mb_strlen($value, 'UTF-8') < 1 || mb_strlen($value, 'UTF-8') > 100 || preg_match(self::BAD_TEXT, $value) === 1) {
                throw new ListingProblem("The value of \"extra\" fact \"{$name}\" must be 1 to 100 characters of plain text.");
            }
            $out[$name] = $value;
        }
        return $out;
    }

    /**
     * A time, written back as `2027-01-28T17:09:00Z`; null when it is allowed to be unset and is.
     *
     * @param array<string, mixed> $holder
     */
    private function time(array $holder, string $key, string $prefix, bool $nullable): ?string
    {
        $field = $prefix . $key;
        if (!array_key_exists($key, $holder) || $holder[$key] === null) {
            if ($nullable) {
                return null;
            }
            throw new ListingProblem("The field \"{$field}\" is missing.");
        }
        $value = $holder[$key];
        $time = is_string($value) ? Time::parse($value) : null;
        if ($time === null) {
            throw new ListingProblem("The field \"{$field}\" must be a UTC time such as 2027-01-28T17:09:00Z.");
        }
        return Time::iso($time);
    }

    /** @param array<string, mixed> $holder */
    private function bool(array $holder, string $key): bool
    {
        if (!array_key_exists($key, $holder)) {
            throw new ListingProblem("The field \"{$key}\" is missing.");
        }
        if (!is_bool($holder[$key])) {
            throw new ListingProblem("The field \"{$key}\" must be true or false.");
        }
        return $holder[$key];
    }

    /** @param array<string, mixed> $holder */
    private function text(array $holder, string $key, string $prefix, int $min, int $max, bool $multiline = false): string
    {
        $field = $prefix . $key;
        if (!array_key_exists($key, $holder)) {
            throw new ListingProblem("The field \"{$field}\" is missing.");
        }
        $value = $holder[$key];
        if (!is_string($value)) {
            throw new ListingProblem("The field \"{$field}\" must be text.");
        }
        $length = mb_strlen($value, 'UTF-8');
        if ($length < $min || $length > $max) {
            throw new ListingProblem("The field \"{$field}\" must be {$min} to {$max} characters (it has {$length}).");
        }
        if (preg_match($multiline ? self::BAD_MULTILINE : self::BAD_TEXT, $value) === 1) {
            throw new ListingProblem("The field \"{$field}\" must be plain text without control characters.");
        }
        if (trim($value) === '') {
            throw new ListingProblem("The field \"{$field}\" must not be blank.");
        }
        return $value;
    }

    /** @param array<string, mixed> $holder */
    private function optionalText(array $holder, string $key, string $prefix, int $max): ?string
    {
        if (!array_key_exists($key, $holder) || $holder[$key] === null) {
            return null;
        }
        return $this->text($holder, $key, $prefix, 1, $max);
    }

    /**
     * @param array<string, mixed> $holder
     * @return array<string, mixed>|null
     */
    private function optionalObject(array $holder, string $key): ?array
    {
        if (!array_key_exists($key, $holder) || $holder[$key] === null) {
            return null;
        }
        return $this->object($holder[$key], "The field \"{$key}\"");
    }

    /** @return array<string, mixed> */
    private function object(mixed $value, string $what): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ListingProblem("{$what} must be a JSON object.");
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[(string) $key] = $item;
        }
        return $out;
    }
}
