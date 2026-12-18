<?php

declare(strict_types=1);

use GamesList\Listing\ListingReader;
use GamesList\Net\AddressGuard;
use GamesList\Net\HttpResponse;

/** Listings and answers the tests build on. */
final class Fixtures
{
    public const string PUBLIC_IP = '93.184.216.34';

    /**
     * A full, valid listing for `$url`; `$changes` replace top-level fields (a null removes an optional one; players and active_players keep their null).
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public static function listing(array $changes = [], string $url = 'https://game.example.org'): array
    {
        $listing = [
            'format' => 1,
            'url' => $url,
            'name' => 'Ashen Baronies at Dragonroost',
            'description' => 'A fast post-apocalyptic round: 30 days, new players welcome.',
            'language' => 'en',
            'engine' => ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'],
            'game' => ['key' => 'baronies', 'name' => 'Ashen Baronies', 'family' => 'empire'],
            'signup_open' => true,
            'players' => 42,
            'active_players' => 17,
            'round' => ['name' => 'Round 1', 'starts_at' => '2026-12-29T17:09:00Z', 'ends_at' => '2027-01-28T17:09:00Z'],
            'icon' => $url . '/favicon.ico',
            'updated_at' => '2026-12-17T10:00:00Z',
            'extra' => ['Turns a day' => '24'],
        ];
        foreach ($changes as $field => $value) {
            if ($value === null && !in_array($field, ['players', 'active_players'], true)) {
                unset($listing[$field]);
            } else {
                $listing[$field] = $value;
            }
        }
        return $listing;
    }

    /**
     * The listing as a 200 answer, the way a game sends it.
     *
     * @param array<string, mixed> $listing
     */
    public static function ok(array $listing): HttpResponse
    {
        return new HttpResponse(200, 'application/json; charset=utf-8', json_encode($listing, JSON_THROW_ON_ERROR));
    }

    public static function status(int $status, string $type = 'text/html'): HttpResponse
    {
        return new HttpResponse($status, $type, '');
    }

    /** The file's address for a game. */
    public static function fileUrl(string $address = 'https://game.example.org'): string
    {
        return $address . ListingReader::PATH;
    }

    /**
     * A guard whose DNS answers from a table; any host not in it gets the public address.
     *
     * @param array<string, list<string>> $hosts
     */
    public static function guard(array $hosts = []): AddressGuard
    {
        return new AddressGuard(static fn(string $host): array => $hosts[$host] ?? [self::PUBLIC_IP]);
    }
}
