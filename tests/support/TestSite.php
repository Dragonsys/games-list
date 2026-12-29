<?php

declare(strict_types=1);

use GamesList\Checker;
use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Data\RateLimiter;
use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Icon\IconStore;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingReader;
use GamesList\Listing\ListingValidator;
use GamesList\Look\Looks;
use GamesList\Tables;
use GamesList\Web\App;

/** The whole list on the test database, with games that answer from a fake transport and a clock the test moves. */
final class TestSite
{
    public int $now = 1_800_000_000;
    public readonly FakeTransport $transport;
    public readonly GameStore $store;
    public readonly Checker $checker;
    public readonly ListingReader $reader;
    public readonly Icons $icons;
    public readonly string $iconDir;
    public readonly App $app;

    /** @param array<string, mixed> $settings Replaces parts of the default settings. */
    public function __construct(
        public readonly PDO $pdo,
        array $settings = [],
        ?string $looksRoot = null,
        ?\GamesList\Net\AddressGuard $guard = null,
        int $rateMax = 20,
    ) {
        $this->transport = new FakeTransport();
        $tables = new Tables(Tables::DEFAULT_PREFIX);
        $this->store = new GameStore($pdo, $tables);
        $clock = fn(): int => $this->now;
        $guard ??= Fixtures::guard();
        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive(['max_games' => 100, 'rate_limit' => ['window' => 600, 'max' => $rateMax], 'remove_after_days' => 3, 'cron' => ['key' => '', 'budget' => 25], 'icon_recheck_days' => 7], $settings);
        $this->iconDir = sys_get_temp_dir() . '/gl_icons_' . bin2hex(random_bytes(6));
        $this->icons = new Icons($this->transport, $guard, new IconStore($this->iconDir), is_int($merged['icon_recheck_days'] ?? null) ? $merged['icon_recheck_days'] : 7);
        $this->reader = new ListingReader($this->transport, $guard, new ListingValidator());
        $this->checker = new Checker($this->store, $this->reader, $this->icons, $clock, 3 * 86400);
        $config = Config::fromArray($merged);
        $this->app = new App(
            $this->store,
            $this->reader,
            new Looks($looksRoot ?? dirname(__DIR__, 2) . '/looks'),
            new RateLimiter($pdo, $tables, 600, $rateMax),
            $this->checker,
            $this->icons,
            $clock,
            $config,
        );
    }

    public function __destruct()
    {
        foreach (glob($this->iconDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->iconDir);
    }

    /**
     * Makes a game that answers with `$listing`, and lists it as if it had joined now.
     *
     * @param array<string, mixed> $changes
     */
    public function addGame(array $changes = [], string $url = 'https://game.example.org'): void
    {
        $listing = Fixtures::listing($changes, $url);
        $this->serve($listing);
        $this->store->save((new ListingValidator())->validate($listing, $url), $this->now);
    }

    /**
     * Makes the game answer with this listing (at its own `url`).
     *
     * @param array<string, mixed> $listing
     */
    public function serve(array $listing): void
    {
        $url = $listing['url'];
        assert(is_string($url));
        $this->transport->answer(Fixtures::fileUrl($url), Fixtures::ok($listing));
    }

    /**
     * @param array<string, string|list<string>> $query
     * @param array<string, string> $cookies
     * @param array<string, string> $headers
     */
    public function get(string $path, array $query = [], array $cookies = [], bool $secure = true, array $headers = []): Response
    {
        return $this->app->handle(new Request('GET', $path, $query, [], $cookies, '203.0.113.9', $secure, $headers));
    }

    /**
     * @param array<string, string> $post
     * @param array<string, string> $cookies
     * @param array<string, string> $headers
     */
    public function post(string $path, array $post = [], array $cookies = [], array $headers = [], string $ip = '203.0.113.9'): Response
    {
        return $this->app->handle(new Request('POST', $path, [], $post, $cookies, $ip, true, $headers));
    }

    public function request(string $method, string $path): Response
    {
        return $this->app->handle(new Request($method, $path));
    }
}
