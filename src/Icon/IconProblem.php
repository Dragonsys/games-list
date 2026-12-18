<?php

declare(strict_types=1);

namespace GamesList\Icon;

/** Why a game's icon could not be fetched or stored. Never stops a join or a check: the game just has no icon. */
final class IconProblem extends \RuntimeException
{
}
