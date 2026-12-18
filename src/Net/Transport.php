<?php

declare(strict_types=1);

namespace GamesList\Net;

/** Fetches one address, for the listing reader and the icon fetcher. Tests give it a fake. */
interface Transport
{
    /**
     * A plain GET that follows no redirect. The connection must go to one of `$addresses` (already checked) and not
     * resolve `$host` again, so the answer to the check cannot change before the connection is made.
     *
     * @param list<string> $addresses
     * @param int $maxBytes The most bytes of body accepted; more is reported as HttpResponse::TOO_BIG.
     * @param list<string> $headers Request headers, each as `Name: value`.
     */
    public function get(string $url, string $host, array $addresses, int $maxBytes, array $headers = []): HttpResponse;
}
