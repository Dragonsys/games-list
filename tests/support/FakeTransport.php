<?php

declare(strict_types=1);

use GamesList\Net\HttpResponse;
use GamesList\Net\Transport;

/**
 * A transport that answers from a table of addresses and records what it was asked. An answer can be a closure, which
 * is given the request headers.
 */
final class FakeTransport implements Transport
{
    /** @var array<string, HttpResponse|Closure(list<string>): HttpResponse> */
    private array $answers = [];

    /** @var list<array{url: string, host: string, addresses: list<string>, maxBytes: int, headers: list<string>}> */
    public array $calls = [];

    /** @param HttpResponse|Closure(list<string>): HttpResponse $answer */
    public function answer(string $url, HttpResponse|Closure $answer): void
    {
        $this->answers[$url] = $answer;
    }

    public function get(string $url, string $host, array $addresses, int $maxBytes, array $headers = []): HttpResponse
    {
        $this->calls[] = ['url' => $url, 'host' => $host, 'addresses' => $addresses, 'maxBytes' => $maxBytes, 'headers' => $headers];
        $answer = $this->answers[$url] ?? new HttpResponse(0, '', '', 'no route to host');
        return $answer instanceof Closure ? $answer($headers) : $answer;
    }

    /**
     * The requests made to addresses that end with `$suffix`.
     *
     * @return list<array{url: string, host: string, addresses: list<string>, maxBytes: int, headers: list<string>}>
     */
    public function callsTo(string $suffix): array
    {
        return array_values(array_filter($this->calls, static fn(array $call): bool => str_ends_with($call['url'], $suffix)));
    }
}
