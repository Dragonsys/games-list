<?php

declare(strict_types=1);

namespace GamesList\Listing;

/** Why an address or a listing cannot be used; the message is shown to the admin who tried to join. */
final class ListingProblem extends \RuntimeException
{
}
