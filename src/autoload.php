<?php

declare(strict_types=1);

/**
 * Class autoloader for the GamesList\ namespace (PSR-4: GamesList\Foo\Bar => src/Foo/Bar.php).
 * Replaces Composer; include this file once from every entry point.
 */

// Only PHP releases that still get security fixes are supported (https://www.php.net/supported-versions.php), with the
// extensions the list uses: curl (reading games, pinned to the checked address), gd (cleaning the games' icons), mbstring
// (text lengths) and pdo_mysql (the database). A web request gets a plain page saying what is missing, instead of failing halfway through a page.
(static function (): void {
    $problems = PHP_VERSION_ID < 80500 ? ['The games list requires PHP 8.5 or newer; this is PHP ' . PHP_VERSION . '.'] : [];
    $missing = array_values(array_filter(['curl', 'gd', 'mbstring', 'pdo_mysql'], static fn(string $e): bool => !extension_loaded($e)));
    if ($missing !== []) {
        $problems[] = 'The games list needs these PHP extensions, which are not enabled: ' . implode(', ', $missing) . '.';
    }
    if ($problems === []) {
        return;
    }
    if (PHP_SAPI === 'cli') {
        throw new \RuntimeException(implode(' ', $problems));
    }
    error_log('Games list: ' . implode(' ', $problems));
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo implode("\n", $problems), "\nEnable them in the server's PHP settings; see docs/INSTALL.md.\n";
    exit(1);
})();

spl_autoload_register(static function (string $class): void {
    $prefix = 'GamesList\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
