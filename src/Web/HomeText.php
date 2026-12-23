<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Config;

/**
 * The heading and introduction of the All Games page (`home.title`, `home.intro`, `home.show_title` and `home.show_intro`
 * in the settings). A title or introduction that is missing, empty after trimming, not text or longer than its limit
 * counts as the default. Only a real `false` in `home.show_title` hides the heading, and only a real `false` in
 * `home.show_intro` hides the introduction; anything else shows them. A hidden heading is still the page's name for
 * the browser tab, screen readers and the privacy policy.
 */
final class HomeText
{
    public const string DEFAULT_TITLE = 'Complete Games List';
    public const string DEFAULT_INTRO = 'Running games built on the Dragonsys engines. Each entry is read from the game\'s own listing about once an hour.';
    public const int MAX_TITLE = 120;
    public const int MAX_INTRO = 500;

    public function __construct(
        public readonly string $title = self::DEFAULT_TITLE,
        public readonly string $intro = self::DEFAULT_INTRO,
        public readonly bool $showIntro = true,
        public readonly bool $showTitle = true,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        return new self(
            self::pick($config->optionalString('home.title'), self::DEFAULT_TITLE, self::MAX_TITLE),
            self::pick($config->optionalString('home.intro'), self::DEFAULT_INTRO, self::MAX_INTRO),
            $config->optionalBool('home.show_intro') ?? true,
            $config->optionalBool('home.show_title') ?? true,
        );
    }

    private static function pick(?string $value, string $default, int $max): string
    {
        $text = trim($value ?? '');
        return $text === '' || mb_strlen($text) > $max ? $default : $text;
    }
}
