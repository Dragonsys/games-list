<?php

declare(strict_types=1);

namespace GamesList\Web;

/** Every piece of text from a listing or the visitor goes through here before it is put in a page. */
final class Html
{
    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
