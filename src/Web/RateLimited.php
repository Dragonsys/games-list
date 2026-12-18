<?php

declare(strict_types=1);

namespace GamesList\Web;

/** The client has used up its reads for now. */
final class RateLimited extends \RuntimeException
{
}
