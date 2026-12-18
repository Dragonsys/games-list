<?php

declare(strict_types=1);

/*
 * For running the list locally with PHP's built-in server, which has no .htaccess:
 *
 *   php -S 127.0.0.1:8080 -t public public/router.php
 *
 * Files in public/ (the plain look) are served as they are; every other request goes to index.php.
 */

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
$file = is_string($path) ? realpath(__DIR__ . $path) : false;
if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && !str_ends_with($file, '.php')) {
    return false;
}
require __DIR__ . '/index.php';
