<?php

declare(strict_types=1);

namespace GamesList\Net;

/** Fetches one address, for the listing reader. Tests give it a fake. */
interface Transport
{
    /**
     * A plain GET that follows no redirect. The connection must go to one of `$addresses` (already checked) and not
     * resolve `$host` again, so the answer to the check cannot change before the connection is made.
     *
     * @param list<string> $addresses
     */
    public function get(string $url, string $host, array $addresses): HttpResponse;
}
