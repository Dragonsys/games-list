<?php

declare(strict_types=1);

namespace GamesList\Web;

use Closure;
use GamesList\Checker;
use GamesList\Config;
use GamesList\Data\GameStore;
use GamesList\Data\Paging;
use GamesList\Data\RateLimiter;
use GamesList\Http\Request;
use GamesList\Http\Response;
use GamesList\Icon\IconStore;
use GamesList\Icon\Icons;
use GamesList\Listing\ListingReader;
use GamesList\Listing\ListingValidator;
use GamesList\Look\Look;
use GamesList\Look\Looks;

/**
 * The web side: routes a request to a page, the feed, a look file or the cron trigger, and puts the security headers
 * on every answer.
 *
 *   /                        the whole list              /games.json         the list as JSON
 *   /<engine>                one engine's view           /join, /leave       the admin's pages
 *   /<engine>/<game>         one game's view             /look/...          files of looks
 *   /icon/<32 hex>.png       a game's stored icon
 *   POST /cron/check         the hourly check, by curl   /assets/...         the plain look (public/assets)
 *   POST /register           a game puts itself on the list; POST /unregister takes it off (JSON, no cookie, no token)
 *   /privacy                 the privacy policy
 */
final class App
{
    /** No script and no inline style anywhere; pictures come from the list itself (a game's icon is kept on the list). */
    public const string CSP = "default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'";

    /** The shortest cron key that switches the trigger on. */
    public const int MIN_CRON_KEY = 32;

    private readonly ListController $lists;
    private readonly JoinController $joins;
    private readonly RegisterController $registrations;

    /** @param Closure(): int $clock */
    public function __construct(
        GameStore $store,
        ListingReader $reader,
        private readonly Looks $looks,
        private readonly RateLimiter $limiter,
        private readonly Checker $checker,
        private readonly Icons $icons,
        private readonly Closure $clock,
        private readonly Config $config,
    ) {
        $this->lists = new ListController($store, $looks, Paging::defaultFrom($config->optionalInt('per_page')), HomeText::fromConfig($config));
        $intake = new Intake($store, $reader, $icons, $limiter, $clock, $config->int('max_games'));
        $this->joins = new JoinController($intake, $looks, $clock);
        $this->registrations = new RegisterController($intake);
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->route($request);
        } catch (\Throwable $e) {
            error_log('Games list: ' . $e);
            $response = Response::html(Layout::page('Something went wrong', '<p>The list could not answer this request. Please try again later.</p>', new Look(), true), 500);
        }
        return $this->secured($response, $request);
    }

    private function route(Request $request): Response
    {
        $segments = $request->segments();
        if ($segments === null) {
            return $this->notFound();
        }
        $first = $segments[0] ?? null;
        $count = count($segments);
        if ($first === 'cron') {
            return $count === 2 && $segments[1] === 'check' ? $this->cron($request) : $this->notFound();
        }
        if ($first === 'join' || $first === 'leave') {
            return $this->admin($request, $first, $count);
        }
        if ($first === 'register' || $first === 'unregister') {
            return $this->registration($request, $first, $count);
        }
        if (!$request->isRead()) {
            return $this->methodNotAllowed('GET, HEAD');
        }
        if ($first === 'look') {
            return $this->look($segments);
        }
        if ($first === 'icon') {
            return $count === 2 ? $this->icon($segments[1]) : $this->notFound();
        }
        if ($first === 'privacy') {
            return $count === 1 ? Response::html(Layout::page('Privacy policy', PrivacyPage::body($this->config), new Look())) : $this->notFound();
        }
        if ($first === 'games.json') {
            return $count === 1 ? $this->lists->feed($request) : $this->notFound();
        }
        if ($count > 2 || ($first !== null && (preg_match(ListingValidator::KEY_PATTERN, $first) !== 1 || in_array($first, ListingValidator::RESERVED_KEYS, true)))) {
            return $this->notFound();
        }
        $second = $segments[1] ?? null;
        if ($second !== null && preg_match(ListingValidator::KEY_PATTERN, $second) !== 1) {
            return $this->notFound();
        }
        return $this->lists->show($request, $first, $second) ?? $this->notFound();
    }

    private function admin(Request $request, string $page, int $count): Response
    {
        if ($count !== 1) {
            return $this->notFound();
        }
        if ($page === 'join' && $request->method === 'POST') {
            return $this->joins->join($request);
        }
        if (!$request->isRead()) {
            return $this->methodNotAllowed($page === 'join' ? 'GET, HEAD, POST' : 'GET, HEAD');
        }
        return $page === 'join' ? $this->joins->join($request) : $this->joins->leave($request);
    }

    /** `POST /register` and `POST /unregister`: a game's own calls. Only POST; a read gets 405. */
    private function registration(Request $request, string $call, int $count): Response
    {
        if ($count !== 1) {
            return $this->notFound();
        }
        if ($request->method !== 'POST') {
            return $this->methodNotAllowed('POST');
        }
        return $call === 'register' ? $this->registrations->register($request) : $this->registrations->unregister($request);
    }

    /** @param list<string> $segments `look/<engine>/<file>` or `look/<engine>/<game>/<file>` */
    private function look(array $segments): Response
    {
        $count = count($segments);
        if ($count !== 3 && $count !== 4) {
            return $this->notFound();
        }
        $file = $this->looks->file($segments[1], $count === 4 ? $segments[2] : null, $segments[$count - 1]);
        $body = $file === null ? false : file_get_contents($file['path']);
        if ($file === null || $body === false) {
            return $this->notFound();
        }
        return new Response(200, $body, ['Content-Type' => $file['type'], 'Cache-Control' => 'public, max-age=3600']);
    }

    /** `/icon/<32 hex>.png`: a stored icon. The name is checked strictly; the `v` in the query only busts the cache. */
    private function icon(string $file): Response
    {
        $png = IconStore::isFileName($file) ? $this->icons->png($file) : null;
        if ($png === null) {
            return $this->notFound();
        }
        return new Response(200, $png, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** `POST /cron/check`: the hourly check, for a cron job that uses curl. Off (404) until `cron.key` is set. */
    private function cron(Request $request): Response
    {
        $key = $this->config->string('cron.key');
        if (strlen($key) < self::MIN_CRON_KEY) {
            return $this->notFound();
        }
        if ($request->method !== 'POST') {
            return $this->methodNotAllowed('POST');
        }
        if (!hash_equals($key, $request->header('x-cron-key') ?? '')) {
            // A wrong key counts against the client's limit, so the key cannot be guessed at speed.
            return $this->limiter->allow($request->ip, ($this->clock)())
                ? Response::text("Forbidden\n", 403)
                : Response::text("Too many requests\n", 429);
        }
        ignore_user_abort(true);
        $summary = $this->checker->run($this->config->int('cron.budget'));
        if ($summary !== null) {
            // The rate limit's old counts go with the hourly check, as in scripts/check_games.php.
            $this->limiter->purge(($this->clock)());
        }
        return $summary === null ? Response::text("A check is already running\n", 409) : Response::text($summary->line() . "\n");
    }

    private function secured(Response $response, Request $request): Response
    {
        $response = $response
            ->withHeader('Content-Security-Policy', self::CSP)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        return $request->secure ? $response->withHeader('Strict-Transport-Security', 'max-age=15552000') : $response;
    }

    private function notFound(): Response
    {
        return Response::html(Layout::page('Not found', '<p>There is nothing at this address. <a href="/">See the list of games</a>.</p>', new Look(), true), 404);
    }

    private function methodNotAllowed(string $allow): Response
    {
        return Response::text("Method not allowed\n", 405)->withHeader('Allow', $allow);
    }
}
