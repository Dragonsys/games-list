<?php

declare(strict_types=1);

namespace GamesList\Web;

/** What putting a listing on the list came to. */
enum Saved
{
    /** A new game. */
    case Added;
    /** A game that was listed already; its entry is refreshed. */
    case Updated;
    /** A new game, and the list holds as many as it may. */
    case Full;
}
