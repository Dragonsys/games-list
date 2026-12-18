<?php

declare(strict_types=1);

namespace GamesList\Listing;

/** What reading a game's listing came to. */
enum Outcome
{
    /** A valid listing. */
    case Listed;
    /** The file answers 404: the admin has opted out. */
    case Gone;
    /** Anything else: no answer, an error, a broken listing. */
    case Failed;
}
