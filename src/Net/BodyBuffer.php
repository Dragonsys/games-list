<?php

declare(strict_types=1);

namespace GamesList\Net;

/** Collects a response body up to a limit; the write that would pass it is refused, which stops the transfer. */
final class BodyBuffer
{
    private string $data = '';
    private bool $exceeded = false;

    public function __construct(private readonly int $limit)
    {
    }

    /** The number of bytes taken; 0 (which makes curl abort) when they would not fit. */
    public function append(string $chunk): int
    {
        if (strlen($this->data) + strlen($chunk) > $this->limit) {
            $this->exceeded = true;
            return 0;
        }
        $this->data .= $chunk;
        return strlen($chunk);
    }

    public function exceeded(): bool
    {
        return $this->exceeded;
    }

    public function contents(): string
    {
        return $this->data;
    }
}
