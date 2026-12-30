<?php

declare(strict_types=1);

namespace GamesList\Wiki;

/**
 * Something the wiki bot tool can explain to its user: a bad option, a missing credentials file, an error from the
 * wiki. The message is safe to print, because nothing that builds one puts a password in it. The code is the exit
 * status the tool ends with.
 */
final class BotProblem extends \RuntimeException
{
    public const int FAILED = 1;
    public const int USAGE = 2;
    public const int MISSING = 3;

    public static function usage(string $message): self
    {
        return new self($message, self::USAGE);
    }
}
