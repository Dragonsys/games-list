<?php

declare(strict_types=1);

namespace GamesList\Listing;

use GamesList\Net\AddressGuard;
use GamesList\Net\CurlTransport;
use GamesList\Net\HttpResponse;
use GamesList\Net\Transport;

/** Reads and checks the listing a game publishes: the one place that makes an outgoing request. */
final class ListingReader
{
    public const string USER_AGENT = 'GameList/1 (+https://games.dragonsys.org)';
    public const string PATH = '/.well-known/game-listing.json';
    public const int MAX_BYTES = 16384;
    public const int TIMEOUT = 10;

    public function __construct(
        private readonly Transport $transport,
        private readonly AddressGuard $guard,
        private readonly ListingValidator $validator,
    ) {
    }

    /** The reader the site and the check job use: real DNS, curl, the user agent and limits of the protocol. */
    public static function standard(): self
    {
        return new self(
            new CurlTransport(self::TIMEOUT, self::USER_AGENT),
            new AddressGuard(),
            new ListingValidator(),
        );
    }

    /** The address as the list keeps it; throws a ListingProblem when the list will not read it. */
    public function address(string $input): string
    {
        return $this->guard->normalize($input);
    }

    /** Reads the listing of the game at `$address` (any form the admin typed; it is normalised first). */
    public function read(string $address): ReadResult
    {
        try {
            return $this->fetch($address);
        } catch (ListingProblem $problem) {
            return ReadResult::failed($problem->getMessage());
        }
    }

    private function fetch(string $input): ReadResult
    {
        try {
            $address = $this->guard->normalize($input);
            $host = $this->guard->hostOf($address);
            $addresses = $this->guard->resolve($host);
        } catch (ListingProblem $problem) {
            return ReadResult::unreachable($problem->getMessage());   // the address is refused, or its host does not resolve to a public address
        }

        $response = $this->transport->get($address . self::PATH, $host, $addresses, self::MAX_BYTES, ['Accept: application/json']);
        if ($response->error === HttpResponse::TIMEOUT) {
            return ReadResult::unreachable('The game did not answer within ' . self::TIMEOUT . ' seconds.');
        }
        if ($response->error === HttpResponse::TOO_BIG) {
            return ReadResult::failed('The listing is larger than 16 KB.');
        }
        if ($response->error !== null) {
            return ReadResult::unreachable('The game could not be reached (' . $response->error . ').');
        }
        if ($response->status === 404) {
            return ReadResult::gone();
        }
        if ($response->status >= 300 && $response->status < 400) {
            return ReadResult::unreachable("The address answered with a redirect ({$response->status}); the list does not follow redirects. The listing must answer at {$address}" . self::PATH . ' itself.');
        }
        if ($response->status !== 200) {
            return ReadResult::unreachable("The address answered with status {$response->status}, not 200.");
        }
        if (!$this->isJson($response->contentType)) {
            return ReadResult::failed('The listing must be sent as Content-Type: application/json; charset=utf-8 (it came as "' . $this->shown($response->contentType) . '").');
        }
        if (strlen($response->body) > self::MAX_BYTES) {
            return ReadResult::failed('The listing is larger than 16 KB.');
        }
        try {
            $data = json_decode($response->body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return ReadResult::failed('The listing is not valid JSON (' . $e->getMessage() . ').');
        }
        return ReadResult::listed($this->validator->validate($data, $address));
    }

    /** `application/json`, with no charset or a UTF-8 one. */
    private function isJson(string $contentType): bool
    {
        $parts = array_map('trim', explode(';', strtolower($contentType)));
        if (array_shift($parts) !== 'application/json') {
            return false;
        }
        foreach ($parts as $parameter) {
            if (str_starts_with($parameter, 'charset=') && trim(substr($parameter, 8), '"') !== 'utf-8') {
                return false;
            }
        }
        return true;
    }

    private function shown(string $contentType): string
    {
        return $contentType === '' ? 'no type' : mb_substr($contentType, 0, 60, 'UTF-8');
    }
}
