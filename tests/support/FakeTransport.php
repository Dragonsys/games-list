<?php

declare(strict_types=1);

use GamesList\Net\HttpResponse;
use GamesList\Net\Transport;

/** A transport that answers from a table of addresses and records what it was asked. */
final class FakeTransport implements Transport
{
    /** @var array<string, HttpResponse|Closure(): HttpResponse> */
    private array $answers = [];

    /** @var list<array{url: string, host: string, addresses: list<string>}> */
    public array $calls = [];

    /** @param HttpResponse|Closure(): HttpResponse $answer */
    public function answer(string $url, HttpResponse|Closure $answer): void
    {
        $this->answers[$url] = $answer;
    }

    public function get(string $url, string $host, array $addresses): HttpResponse
    {
        $this->calls[] = ['url' => $url, 'host' => $host, 'addresses' => $addresses];
        $answer = $this->answers[$url] ?? new HttpResponse(0, '', '', 'no route to host');
        return $answer instanceof Closure ? $answer() : $answer;
    }
}
