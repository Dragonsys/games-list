<?php

declare(strict_types=1);

use GamesList\Listing\ListingProblem;
use GamesList\Listing\ListingValidator;

final class ListingValidatorTest extends TestCase
{
    private const string ADDRESS = 'https://game.example.org';

    /** @param array<string, mixed> $listing */
    private function check(array $listing): void
    {
        (new ListingValidator())->validate($listing, self::ADDRESS);
    }

    /** @param array<string, mixed> $listing */
    private function refused(array $listing, string $fragment, string $what): void
    {
        $this->assertThrows(fn() => $this->check($listing), ListingProblem::class, $fragment, $what);
    }

    public function testAFullListingIsAccepted(): void
    {
        $listing = Fixtures::listing();
        $clean = (new ListingValidator())->validate($listing, self::ADDRESS);
        $this->assertSame($listing, $clean, 'a valid listing comes back as it is');
        $this->assertSame(['key', 'name', 'family'], array_keys($clean['game'] ?? []), 'game fields keep their order');
    }

    public function testTheSmallestListingIsAccepted(): void
    {
        $minimal = [
            'format' => 1, 'url' => self::ADDRESS, 'name' => 'A', 'description' => 'B', 'language' => 'en',
            'engine' => ['key' => 'bnt', 'name' => 'bnt-enhanced', 'version' => '1.2.3'],
            'signup_open' => false, 'players' => null, 'active_players' => null, 'updated_at' => '2026-12-17T10:00:00Z',
        ];
        $this->assertSame($minimal, (new ListingValidator())->validate($minimal, self::ADDRESS), 'no game, round, icon or extra');
    }

    public function testUnknownFieldsAreDroppedAndTimesAreWrittenBack(): void
    {
        $listing = Fixtures::listing([
            'future_field' => ['anything' => 1],
            'updated_at' => '2026-12-17T10:00:00.123Z',
            'game' => ['key' => 'baronies', 'name' => 'Ashen Baronies', 'colour' => 'red'],
            'round' => ['starts_at' => '2026-12-29T17:09:00.5Z', 'ends_at' => null, 'note' => 'x'],
        ]);
        $clean = (new ListingValidator())->validate($listing, self::ADDRESS);
        $this->assertSame(array_keys(Fixtures::listing()), array_keys($clean), 'an unknown field is dropped');
        $this->assertSame('2026-12-17T10:00:00Z', $clean['updated_at'], 'a fraction is dropped');
        $this->assertSame(['key' => 'baronies', 'name' => 'Ashen Baronies'], $clean['game'] ?? null, 'a game has no unknown fields and no family');
        $this->assertSame(['starts_at' => '2026-12-29T17:09:00Z', 'ends_at' => null], $clean['round'] ?? null, 'a round with one unset time');
    }

    public function testOptionalFieldsMayBeNullOrLeftOut(): void
    {
        $clean = (new ListingValidator())->validate(Fixtures::listing(['icon' => null, 'extra' => null, 'game' => null, 'round' => null]), self::ADDRESS);
        foreach (['icon', 'extra', 'game', 'round'] as $field) {
            $this->assertTrue(!array_key_exists($field, $clean), "{$field} left out");
        }
        $explicit = array_merge(Fixtures::listing(), ['icon' => null, 'extra' => null, 'game' => null, 'round' => null]);
        $this->assertSame($clean, (new ListingValidator())->validate($explicit, self::ADDRESS), 'null is the same as left out');
        $this->assertSame([], ((new ListingValidator())->validate(Fixtures::listing(['extra' => []]), self::ADDRESS))['extra'] ?? null, 'an empty extra object');
    }

    public function testEveryRequiredFieldMustBeThere(): void
    {
        foreach (['format', 'url', 'name', 'description', 'language', 'engine', 'signup_open', 'players', 'active_players', 'updated_at'] as $field) {
            $listing = Fixtures::listing();
            unset($listing[$field]);
            $this->refused($listing, '"' . $field . '"', "{$field} missing");
        }
        foreach (['key', 'name', 'version'] as $field) {
            $engine = ['key' => 'realmforge', 'name' => 'RealmForge', 'version' => '0.5.0'];
            unset($engine[$field]);
            $this->refused(Fixtures::listing(['engine' => $engine]), '"engine.' . $field . '"', "engine.{$field} missing");
        }
        foreach (['key', 'name'] as $field) {
            $game = ['key' => 'baronies', 'name' => 'Ashen Baronies'];
            unset($game[$field]);
            $this->refused(Fixtures::listing(['game' => $game]), '"game.' . $field . '"', "game.{$field} missing");
        }
    }

    public function testTheFormatMustBeOne(): void
    {
        foreach ([2, 0, '1', 1.0, true, null, [1]] as $format) {
            $listing = array_merge(Fixtures::listing(), ['format' => $format]);
            $this->refused($listing, $format === null ? 'format' : 'format', 'format ' . json_encode($format));
        }
        $this->refused(Fixtures::listing(['format' => 2]), 'format this list does not know', 'a later format');
    }

    public function testTheUrlMustBeTheAddressItWasReadFrom(): void
    {
        $this->refused(Fixtures::listing(['url' => 'https://other.example.org']), 'must be the same', 'another host');
        $this->refused(Fixtures::listing(['url' => 'https://game.example.org/']), 'must be the same', 'a closing slash');
        $this->refused(Fixtures::listing(['url' => 'https://Game.example.org']), 'must be the same', 'another case');
        $this->refused(Fixtures::listing(['url' => 'http://game.example.org']), 'must be the same', 'http');
        $this->refused(Fixtures::listing(['url' => 5]), '"url" must be text', 'a number');
    }

    public function testTextFieldsHaveLimits(): void
    {
        $this->check(Fixtures::listing(['name' => str_repeat('n', 80), 'description' => str_repeat('d', 500)]));
        $this->check(Fixtures::listing(['name' => str_repeat("\u{1F409}", 80)]));
        $this->refused(Fixtures::listing(['name' => str_repeat('n', 81)]), '1 to 80 characters', 'name too long');
        $this->refused(Fixtures::listing(['name' => str_repeat("\u{1F409}", 81)]), '1 to 80 characters', 'name too long in emoji');
        $this->refused(Fixtures::listing(['name' => '']), '1 to 80 characters', 'name empty');
        $this->refused(Fixtures::listing(['name' => '   ']), 'must not be blank', 'name blank');
        $this->refused(Fixtures::listing(['name' => 7]), 'must be text', 'name a number');
        $this->refused(Fixtures::listing(['description' => str_repeat('d', 501)]), '1 to 500 characters', 'description too long');
        $this->refused(Fixtures::listing(['description' => '']), '1 to 500 characters', 'description empty');
        $this->refused(Fixtures::listing(['description' => " \n "]), 'must not be blank', 'description blank');
        $this->refused(Fixtures::listing(['engine' => ['key' => 'realmforge', 'name' => str_repeat('e', 81), 'version' => '1.0.0']]), 'engine.name', 'engine name too long');
    }

    public function testTextHasNoControlCharacters(): void
    {
        $this->check(Fixtures::listing(['description' => "Line one\nLine two\r\n\tindented"]));
        $this->refused(Fixtures::listing(['name' => "Two\nlines"]), 'control characters', 'newline in a name');
        $this->refused(Fixtures::listing(['name' => "Tab\there"]), 'control characters', 'tab in a name');
        $this->refused(Fixtures::listing(['name' => "Nul\0"]), 'control characters', 'NUL in a name');
        $this->refused(Fixtures::listing(['description' => "Bell\x07"]), 'control characters', 'bell in the description');
        $this->refused(Fixtures::listing(['description' => "Escape\x1B[31m"]), 'control characters', 'escape in the description');
        $this->refused(Fixtures::listing(['name' => "Right\u{202E}to left"]), 'control characters', 'right-to-left override');
        $this->refused(Fixtures::listing(['name' => "Isolate\u{2066}x"]), 'control characters', 'bidi isolate');
        $this->refused(Fixtures::listing(['name' => "C1\u{0085}"]), 'control characters', 'C1 control');
        $this->check(Fixtures::listing(['name' => 'Gr' . "\u{00FC}" . 'nde & <b>tags</b> "quoted"']));
    }

    public function testTheLanguageMustBeATag(): void
    {
        foreach (['en', 'de-AT', 'pt-BR', 'zh-Hant-TW', 'EN'] as $good) {
            $this->check(Fixtures::listing(['language' => $good]));
        }
        foreach (['e', 'english_us', 'en_US', 'en-', '-en', 'en us', '12', 'en--US', 'de-AT-a-b-c-d-e-f'] as $bad) {
            $this->refused(Fixtures::listing(['language' => $bad]), 'language', "language {$bad}");
        }
    }

    public function testTheEngineNeedsAKeyANameAndAVersion(): void
    {
        $this->check(Fixtures::listing(['engine' => ['key' => 'bnt', 'name' => 'x', 'version' => '10.20.30']]));
        $this->refused(Fixtures::listing(['engine' => 'realmforge']), 'must be a JSON object', 'engine a string');
        $this->refused(Fixtures::listing(['engine' => ['realmforge']]), 'must be a JSON object', 'engine a list');
        foreach (['RealmForge', 'real forge', 'real_forge', '-realmforge', str_repeat('a', 41), 'realm.forge', ''] as $key) {
            $this->refused(Fixtures::listing(['engine' => ['key' => $key, 'name' => 'x', 'version' => '1.0.0']]), 'engine.key', "engine key {$key}");
        }
        foreach (ListingValidator::RESERVED_KEYS as $key) {
            $this->refused(Fixtures::listing(['engine' => ['key' => $key, 'name' => 'x', 'version' => '1.0.0']]), 'reserved', "engine key {$key}");
        }
        $this->refused(Fixtures::listing(['engine' => ['key' => 'wiki', 'name' => 'x', 'version' => '1.0.0']]), 'reserved', 'engine key wiki');
        $this->check(Fixtures::listing(['engine' => ['key' => 'wikis', 'name' => 'x', 'version' => '1.0.0']]));
        $this->check(Fixtures::listing(['engine' => ['key' => 'x', 'name' => 'x', 'version' => '1.0.0'], 'game' => ['key' => 'wiki', 'name' => 'x']]));
        foreach (['1.0', '1', '1.0.0-dev', 'v1.0.0', '1.0.0.0', 'one', '1.a.0', ''] as $version) {
            $this->refused(Fixtures::listing(['engine' => ['key' => 'realmforge', 'name' => 'x', 'version' => $version]]), 'engine.version', "version {$version}");
        }
    }

    public function testTheGameIsOptionalButCheckedWhenGiven(): void
    {
        $this->check(Fixtures::listing(['game' => ['key' => 'blitz', 'name' => 'Blitz']]));
        $this->refused(Fixtures::listing(['game' => ['key' => 'Blitz', 'name' => 'Blitz']]), 'game.key', 'upper case game key');
        $this->refused(Fixtures::listing(['game' => ['key' => 'blitz', 'name' => '']]), 'game.name', 'empty game name');
        $this->refused(Fixtures::listing(['game' => ['key' => 'blitz', 'name' => 'Blitz', 'family' => str_repeat('f', 41)]]), 'game.family', 'family too long');
        $this->refused(Fixtures::listing(['game' => 'blitz']), 'must be a JSON object', 'game a string');
        $this->check(Fixtures::listing(['game' => ['key' => 'join', 'name' => 'A game called join']]));
    }

    public function testSignupMustBeABoolean(): void
    {
        foreach (['yes', 1, 0, 'true', null] as $value) {
            $listing = array_merge(Fixtures::listing(), ['signup_open' => $value]);
            $this->refused($listing, 'signup_open', 'signup_open ' . json_encode($value));
        }
        $this->check(Fixtures::listing(['signup_open' => false]));
    }

    public function testPlayerCountsAreWholeNumbersOrNull(): void
    {
        $this->check(Fixtures::listing(['players' => 0, 'active_players' => 0]));
        $this->check(Fixtures::listing(['players' => 5, 'active_players' => 5]));
        (new ListingValidator())->validate(array_merge(Fixtures::listing(), ['players' => null, 'active_players' => null]), self::ADDRESS);
        $this->refused(array_merge(Fixtures::listing(), ['players' => -1, 'active_players' => 0]), '"players"', 'negative');
        $this->refused(array_merge(Fixtures::listing(), ['players' => 1.5, 'active_players' => 0]), '"players"', 'fraction');
        $this->refused(array_merge(Fixtures::listing(), ['players' => '3', 'active_players' => 0]), '"players"', 'text');
        $this->refused(array_merge(Fixtures::listing(), ['players' => 2000000000, 'active_players' => 0]), '"players"', 'too many');
        $this->refused(array_merge(Fixtures::listing(), ['players' => 3, 'active_players' => 4]), 'more than "players"', 'active over players');
        $this->refused(array_merge(Fixtures::listing(), ['players' => 3, 'active_players' => -1]), '"active_players"', 'negative active');
        $this->refused(array_merge(Fixtures::listing(), ['players' => null, 'active_players' => -1]), '"active_players"', 'negative active without players');
        $this->refused(array_merge(Fixtures::listing(), ['players' => null, 'active_players' => '3']), '"active_players"', 'text active without players');
    }

    public function testEachCountCanBeHiddenOnItsOwn(): void
    {
        $onlyActive = (new ListingValidator())->validate(array_merge(Fixtures::listing(), ['players' => null, 'active_players' => 3]), self::ADDRESS);
        $this->assertSame([null, 3], [$onlyActive['players'], $onlyActive['active_players']], 'only the active count');
        $onlyPlayers = (new ListingValidator())->validate(array_merge(Fixtures::listing(), ['players' => 3, 'active_players' => null]), self::ADDRESS);
        $this->assertSame([3, null], [$onlyPlayers['players'], $onlyPlayers['active_players']], 'only the player count');
        $big = (new ListingValidator())->validate(array_merge(Fixtures::listing(), ['players' => null, 'active_players' => 500]), self::ADDRESS);
        $this->assertSame(500, $big['active_players'], 'with no player count there is nothing to compare the active count with');
    }

    public function testARoundHasUtcTimes(): void
    {
        $this->check(Fixtures::listing(['round' => ['starts_at' => null, 'ends_at' => null]]));
        $this->check(Fixtures::listing(['round' => []]));
        $this->check(Fixtures::listing(['round' => ['name' => 'R', 'starts_at' => '2026-12-29T17:09:00Z']]));
        foreach (['2026-12-29', '2026-12-29 17:09:00', '2026-12-29T17:09:00', '2026-12-29T17:09:00+01:00', '2026-02-31T10:00:00Z', 'soon', 5, true] as $bad) {
            $this->refused(Fixtures::listing(['round' => ['starts_at' => $bad, 'ends_at' => null]]), 'round.starts_at', 'starts_at ' . json_encode($bad));
            $this->refused(Fixtures::listing(['round' => ['starts_at' => null, 'ends_at' => $bad]]), 'round.ends_at', 'ends_at ' . json_encode($bad));
        }
        $this->refused(Fixtures::listing(['round' => ['name' => str_repeat('r', 81)]]), 'round.name', 'round name too long');
        $this->refused(Fixtures::listing(['round' => 'Round 1']), 'must be a JSON object', 'round a string');
        $this->refused(Fixtures::listing(['updated_at' => '2026-12-17']), 'updated_at', 'updated_at a date');
        $this->refused(array_merge(Fixtures::listing(), ['updated_at' => null]), 'updated_at', 'updated_at null');
    }

    public function testTheIconIsOnTheGamesOwnHost(): void
    {
        $this->check(Fixtures::listing(['icon' => 'https://game.example.org/img/icon.png']));
        $this->check(Fixtures::listing(['icon' => 'https://GAME.example.org:443/icon.png']));
        foreach (['http://game.example.org/icon.png', 'https://other.example.org/icon.png', 'https://cdn.game.example.org/i.png',
            'https://game.example.org:8443/i.png', 'https://user@game.example.org/i.png', '//game.example.org/i.png', '/icon.png',
            'https://game.example.org/a b.png', 'javascript:alert(1)', 'data:image/png;base64,AAAA'] as $icon) {
            $this->refused(Fixtures::listing(['icon' => $icon]), 'icon', "icon {$icon}");
        }
        $this->refused(Fixtures::listing(['icon' => 5]), 'icon', 'icon a number');
    }

    public function testExtraFactsHaveLimits(): void
    {
        $eight = [];
        for ($i = 1; $i <= 8; $i++) {
            $eight["Fact {$i}"] = "Value {$i}";
        }
        $this->check(Fixtures::listing(['extra' => $eight]));
        $this->check(Fixtures::listing(['extra' => [str_repeat('n', 32) => str_repeat('v', 100)]]));
        $this->refused(Fixtures::listing(['extra' => $eight + ['Ninth' => 'x']]), 'more than 8', 'nine facts');
        $this->refused(Fixtures::listing(['extra' => [str_repeat('n', 33) => 'x']]), '1 to 32 characters', 'name too long');
        $this->refused(Fixtures::listing(['extra' => ['' => 'x']]), '1 to 32 characters', 'empty name');
        $this->refused(Fixtures::listing(['extra' => ['Name' => str_repeat('v', 101)]]), '1 to 100 characters', 'value too long');
        $this->refused(Fixtures::listing(['extra' => ['Name' => '']]), '1 to 100 characters', 'empty value');
        $this->refused(Fixtures::listing(['extra' => ['Name' => 24]]), '1 to 100 characters', 'a number as a value');
        $this->refused(Fixtures::listing(['extra' => ['Name' => ['x']]]), '1 to 100 characters', 'a list as a value');
        $this->refused(Fixtures::listing(['extra' => ["Bad\nname" => 'x']]), '1 to 32 characters', 'a newline in a name');
        $this->refused(Fixtures::listing(['extra' => ['Name' => "bad\nvalue"]]), '1 to 100 characters', 'a newline in a value');
        $this->refused(Fixtures::listing(['extra' => ['one', 'two']]), 'must be a JSON object', 'a list');
        $numeric = (new ListingValidator())->validate(Fixtures::listing(['extra' => ['2026' => 'The year']]), self::ADDRESS);
        $this->assertSame(['2026' => 'The year'], $numeric['extra'] ?? null, 'a name that is a number is kept as text');
    }

    public function testOnlyAnObjectIsAListing(): void
    {
        foreach ([null, 'text', 5, true, [1, 2]] as $value) {
            $this->assertThrows(fn() => (new ListingValidator())->validate($value, self::ADDRESS), ListingProblem::class, 'JSON object', json_encode($value) ?: 'value');
        }
    }
}
