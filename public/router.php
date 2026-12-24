<?php

declare(strict_types=1);

/*
 * For running the list locally with PHP's built-in server, which has no .htaccess:
 *
 *   php -S 127.0.0.1:8080 -t public public/router.php
 *
 * Files in public/ (the plain look and the game pages) are served as they are, and so is a folder with an index.html;
 * every other request goes to index.php.
 */

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
$file = is_string($path) ? realpath(__DIR__ . $path) : false;
if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && !str_ends_with($file, '.php')) {
    return false;
}
if ($file !== false && is_dir($file) && is_file($file . DIRECTORY_SEPARATOR . 'index.html') && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR)) {
    if (!str_ends_with((string) $path, '/')) {
        header('Location: ' . $path . '/', true, 301);
        return true;
    }
    return false;
}
require __DIR__ . '/index.php';
