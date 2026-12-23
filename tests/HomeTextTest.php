<?php

declare(strict_types=1);

use GamesList\Config;
use GamesList\Web\HomeText;

/** The heading and introduction of the All Games page, as the settings give them. No database needed. */
final class HomeTextTest extends TestCase
{
    public function testTheShippedSettingsAreTheDefaults(): void
    {
        $shipped = Config::load(dirname(__DIR__));
        $text = HomeText::fromConfig($shipped);
        $this->assertSame(HomeText::DEFAULT_TITLE, $text->title, 'config.php holds the default title');
        $this->assertSame(HomeText::DEFAULT_INTRO, $text->intro, 'config.php holds the default intro');
        $this->assertSame($text->title, (new HomeText())->title, 'and so does a plain HomeText');
        $this->assertSame('Complete Games List', $text->title, 'the title as it always was');
    }

    public function testMissingSettingsAreTheDefaults(): void
    {
        foreach ([[], ['home' => []], ['home' => 'text']] as $values) {
            $text = HomeText::fromConfig(Config::fromArray($values));
            $this->assertSame(HomeText::DEFAULT_TITLE, $text->title, 'title for ' . json_encode($values));
            $this->assertSame(HomeText::DEFAULT_INTRO, $text->intro, 'intro for ' . json_encode($values));
        }
    }

    public function testAGoodValueIsUsedTrimmed(): void
    {
        $text = HomeText::fromConfig(Config::fromArray(['home' => ['title' => "  Every Game  \n", 'intro' => ' Pick one. ']]));
        $this->assertSame('Every Game', $text->title, 'title');
        $this->assertSame('Pick one.', $text->intro, 'intro');
        $limits = HomeText::fromConfig(Config::fromArray(['home' => ['title' => str_repeat('t', 120), 'intro' => str_repeat('i', 500)]]));
        $this->assertSame(120, strlen($limits->title), 'a title of exactly 120 characters');
        $this->assertSame(500, strlen($limits->intro), 'an intro of exactly 500 characters');
    }

    public function testAnEmptyWrongOrTooLongValueIsTheDefault(): void
    {
        foreach (['', '   ', "\n\t", 7, 2.5, true, null, ['x'], str_repeat('t', 121)] as $bad) {
            $text = HomeText::fromConfig(Config::fromArray(['home' => ['title' => $bad]]));
            $this->assertSame(HomeText::DEFAULT_TITLE, $text->title, 'title ' . var_export($bad, true));
        }
        foreach (['', ' ', 7, false, null, [], str_repeat('i', 501)] as $bad) {
            $text = HomeText::fromConfig(Config::fromArray(['home' => ['intro' => $bad]]));
            $this->assertSame(HomeText::DEFAULT_INTRO, $text->intro, 'intro ' . var_export($bad, true));
        }
        $mixed = HomeText::fromConfig(Config::fromArray(['home' => ['title' => 'Our Games', 'intro' => '']]));
        $this->assertSame('Our Games', $mixed->title, 'a good title survives a bad intro');
        $this->assertSame(HomeText::DEFAULT_INTRO, $mixed->intro, 'the bad intro is the default');
    }

    public function testTheIntroIsShownUnlessTheSwitchIsReallyFalse(): void
    {
        $this->assertTrue(Config::load(dirname(__DIR__))->optionalBool('home.show_intro') === true, 'config.php shows it');
        $this->assertTrue((new HomeText())->showIntro, 'and so does a plain HomeText');
        $this->assertTrue(HomeText::fromConfig(Config::fromArray([]))->showIntro, 'no setting at all');
        $this->assertTrue(HomeText::fromConfig(Config::fromArray(['home' => ['show_intro' => true]]))->showIntro, 'true');
        $this->assertTrue(!HomeText::fromConfig(Config::fromArray(['home' => ['show_intro' => false]]))->showIntro, 'false hides it');
        foreach ([0, 1, '', 'false', 'no', null, [], ['x'], 0.0] as $notABool) {
            $text = HomeText::fromConfig(Config::fromArray(['home' => ['show_intro' => $notABool]]));
            $this->assertTrue($text->showIntro, 'shown for ' . var_export($notABool, true));
        }
        $hidden = HomeText::fromConfig(Config::fromArray(['home' => ['intro' => 'Pick one.', 'show_intro' => false]]));
        $this->assertSame('Pick one.', $hidden->intro, 'the text is kept when it is hidden');
    }

    public function testTheTitleIsShownUnlessTheSwitchIsReallyFalse(): void
    {
        $this->assertTrue(Config::load(dirname(__DIR__))->optionalBool('home.show_title') === true, 'config.php shows it');
        $this->assertTrue((new HomeText())->showTitle, 'and so does a plain HomeText');
        $this->assertTrue(HomeText::fromConfig(Config::fromArray([]))->showTitle, 'no setting at all');
        $this->assertTrue(HomeText::fromConfig(Config::fromArray(['home' => ['show_title' => true]]))->showTitle, 'true');
        $this->assertTrue(!HomeText::fromConfig(Config::fromArray(['home' => ['show_title' => false]]))->showTitle, 'false hides it');
        foreach ([0, 1, '', 'false', 'no', null, [], ['x'], 0.0] as $notABool) {
            $text = HomeText::fromConfig(Config::fromArray(['home' => ['show_title' => $notABool]]));
            $this->assertTrue($text->showTitle, 'shown for ' . var_export($notABool, true));
        }
        $hidden = HomeText::fromConfig(Config::fromArray(['home' => ['title' => 'Our Games', 'show_title' => false]]));
        $this->assertSame('Our Games', $hidden->title, 'the text is kept when it is hidden');
        $this->assertTrue($hidden->showIntro, 'and the introduction is a switch of its own');
    }

    public function testLengthCountsCharactersNotBytes(): void
    {
        $text = HomeText::fromConfig(Config::fromArray(['home' => ['title' => str_repeat("\u{00E9}", 120)]]));
        $this->assertSame(120, mb_strlen($text->title), '120 accented characters fit');
    }
}
