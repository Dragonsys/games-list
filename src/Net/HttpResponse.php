<?php

declare(strict_types=1);

namespace GamesList\Net;

/** What a read of a game's listing file got back. `status` is 0 when no answer came; `error` says why. */
final class HttpResponse
{
    public const string TIMEOUT = 'timeout';
    public const string TOO_BIG = 'too_big';

    public function __construct(
        public readonly int $status,
        public readonly string $contentType,
        public readonly string $body,
        public readonly ?string $error = null,
    ) {
    }
}
