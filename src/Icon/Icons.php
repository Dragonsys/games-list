<?php

declare(strict_types=1);

namespace GamesList\Icon;

use GamesList\Listing\ListingProblem;
use GamesList\Listing\ListingReader;
use GamesList\Net\AddressGuard;
use GamesList\Net\CurlTransport;
use GamesList\Net\HttpResponse;
use GamesList\Net\Transport;

/**
 * A game's icon, fetched once and kept on the list, so a visitor's browser never loads anything from a game's server.
 *
 * The icon is fetched when a game joins, when the icon's address changes, when the stored file is missing, and about
 * once a week (`icon_recheck_days`) as a conditional request: the same address can hold a new picture, so the stored
 * ETag and Last-Modified go back to the server, and a 304 keeps the file. A failed fetch never stops a join or a check:
 * the game has no icon, the reason is kept in its row, and the list tries again a day later.
 *
 * The fetch is guarded like a listing read (https, port 443, a public address checked and pinned, no redirect, 10
 * seconds) but allows 64 KB, and only an address on the game's own host is fetched.
 */
final class Icons
{
    public const int MAX_BYTES = 65536;

    /** Seconds before a failed fetch is tried again. */
    public const int RETRY_AFTER = 86400;

    public function __construct(
        private readonly Transport $transport,
        private readonly AddressGuard $guard,
        private readonly IconStore $store,
        private readonly int $recheckDays,
    ) {
    }

    /** The icons the site and the check job use: real DNS and curl, the folder `storage/icons` below `$root`. */
    public static function standard(string $root, int $recheckDays): self
    {
        return new self(
            new CurlTransport(ListingReader::TIMEOUT, ListingReader::USER_AGENT),
            new AddressGuard(),
            new IconStore($root . '/storage/icons'),
            $recheckDays,
        );
    }

    public function store(): IconStore
    {
        return $this->store;
    }

    /** The bytes of a stored icon by file name (`<32 hex>.png`); null when there is none. */
    public function png(string $file): ?string
    {
        return $this->store->read($file);
    }

    /** Removes a game's icon file (the game left the list). */
    public function remove(string $gameUrl): void
    {
        $this->store->delete($gameUrl);
    }

    /**
     * Does what the game's icon needs now and says what to keep in its row. Never throws.
     *
     * @param string|null $iconUrl The icon address in the game's listing (null when it has none).
     * @param IconState|null $current What the row holds now.
     * @return IconState|null Null when the game has no icon address.
     */
    public function sync(string $gameUrl, ?string $iconUrl, ?IconState $current, int $now): ?IconState
    {
        if ($iconUrl === null) {
            $this->store->delete($gameUrl);
            return null;
        }
        $known = $current !== null && $current->src === $iconUrl ? $current : null;   // what the row holds for this very address
        $kept = $known !== null && $known->stored() && $this->store->has($gameUrl) ? $known : null;   // a picture that is still there
        if ($kept !== null && $now - $kept->checkedAt < $this->recheckDays * 86400) {
            return $kept;
        }
        if ($known !== null && !$known->stored() && $now - $known->checkedAt < self::RETRY_AFTER) {
            return $known;   // it failed lately: wait before trying again
        }
        $conditional = $kept !== null && ($kept->etag !== null || $kept->modified !== null) ? $kept : null;

        try {
            return $this->fetch($gameUrl, $iconUrl, $conditional, $now);
        } catch (IconProblem|ListingProblem $problem) {
            $error = mb_substr($problem->getMessage(), 0, 255, 'UTF-8');
            if ($kept !== null) {
                // A recheck failed: the stored picture is still the best there is.
                return new IconState($iconUrl, $kept->etag, $kept->modified, $kept->hash, $now, $error);
            }
            $this->store->delete($gameUrl);
            return new IconState($iconUrl, null, null, null, $now, $error);
        }
    }

    /**
     * @throws IconProblem|ListingProblem
     */
    private function fetch(string $gameUrl, string $iconUrl, ?IconState $conditional, int $now): IconState
    {
        $parts = parse_url($iconUrl);
        $host = is_array($parts) && isset($parts['host']) ? strtolower($parts['host']) : '';
        $gameHost = strtolower($this->guard->hostOf($gameUrl));
        if (stripos($iconUrl, 'https://') !== 0 || $host === '' || $host !== $gameHost || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new IconProblem('The icon is not an https address on the game\'s own host.');
        }
        $addresses = $this->guard->resolve($host);

        $headers = ['Accept: image/png, image/*'];
        if ($conditional !== null) {
            if ($conditional->etag !== null) {
                $headers[] = 'If-None-Match: ' . $conditional->etag;
            }
            if ($conditional->modified !== null) {
                $headers[] = 'If-Modified-Since: ' . $conditional->modified;
            }
        }
        $response = $this->transport->get($iconUrl, $host, $addresses, self::MAX_BYTES, $headers);

        if ($response->error === HttpResponse::TIMEOUT) {
            throw new IconProblem('The icon did not arrive within ' . ListingReader::TIMEOUT . ' seconds.');
        }
        if ($response->error === HttpResponse::TOO_BIG) {
            throw new IconProblem('The icon is larger than 64 KB.');
        }
        if ($response->error !== null) {
            throw new IconProblem('The icon could not be reached (' . $response->error . ').');
        }
        if ($response->status === 304 && $conditional !== null && $conditional->hash !== null) {
            return new IconState($iconUrl, $response->etag ?? $conditional->etag, $response->lastModified ?? $conditional->modified, $conditional->hash, $now, null);
        }
        if ($response->status >= 300 && $response->status < 400) {
            throw new IconProblem("The icon address answered with {$response->status}; the list follows no redirect.");
        }
        if ($response->status !== 200) {
            throw new IconProblem("The icon address answered with status {$response->status}, not 200.");
        }
        if (strlen($response->body) > self::MAX_BYTES) {
            throw new IconProblem('The icon is larger than 64 KB.');
        }
        $png = IconImage::toPng($response->body);
        $this->store->write($gameUrl, $png);
        return new IconState($iconUrl, $response->etag, $response->lastModified, hash('sha256', $png), $now, null);
    }
}
