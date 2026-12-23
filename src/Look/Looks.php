<?php

declare(strict_types=1);

namespace GamesList\Look;

use GamesList\Listing\ListingValidator;

/**
 * The looks in `looks/`: a folder for an engine, and one inside it for a game. A game's look falls back to its
 * engine's for anything it leaves out, and an engine's to the plain look. Looks hold no script.
 *
 * Only the files below are ever read, and only from folders named by valid keys, so no request can leave `looks/`.
 */
final class Looks
{
    public const array COLUMNS = ['name', 'description', 'game', 'signup', 'players', 'round', 'language', 'checked', 'extra'];

    /** What a look can contain, and the type each file is served as. */
    private const array TYPES = [
        'style.css' => 'text/css; charset=utf-8',
        'header.png' => 'image/png',
        'header.jpg' => 'image/jpeg',
        'header.webp' => 'image/webp',
        'background.png' => 'image/png',
        'background.jpg' => 'image/jpeg',
        'background.webp' => 'image/webp',
        'icon.png' => 'image/png',
        'logo.png' => 'image/png',
        'logo.webp' => 'image/webp',
    ];

    private readonly string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim($root, '/\\');
    }

    /** True when the engine has a look folder. */
    public function has(string $engine, ?string $game = null): bool
    {
        return $this->directory($engine, $game) !== null;
    }

    /** The look for a view: the game's over the engine's, field by field (the stylesheets stack, the engine's first). */
    public function resolve(string $engine, ?string $game = null): Look
    {
        $title = $intro = $columns = $header = $icon = $logo = $logoWidth = $logoHeight = $showTitle = null;
        $styles = [];
        foreach ($game === null ? [null] : [null, $game] as $level) {
            $dir = $this->directory($engine, $level);
            if ($dir === null) {
                continue;
            }
            $data = $this->data($dir);
            $title = $data['title'] ?? $title;
            $intro = $data['intro'] ?? $intro;
            $columns = $data['columns'] ?? $columns;
            $showTitle = $data['show_title'] ?? $showTitle;
            $prefix = '/look/' . $engine . ($level === null ? '' : '/' . $level) . '/';
            if (is_file($dir . '/style.css')) {
                $styles[] = $prefix . 'style.css?v=' . (int) filemtime($dir . '/style.css');
            }
            $header = $this->picture($dir, 'header', $prefix) ?? $header;
            $icon = is_file($dir . '/icon.png') ? $prefix . 'icon.png?v=' . (int) filemtime($dir . '/icon.png') : $icon;
            foreach (['png', 'webp'] as $extension) {
                $file = "{$dir}/logo.{$extension}";
                if (is_file($file)) {
                    $logo = "{$prefix}logo.{$extension}?v=" . (int) filemtime($file);
                    $size = @getimagesize($file); // A file that is not a readable picture just has no size.
                    $logoWidth = $size === false ? null : $size[0];
                    $logoHeight = $size === false ? null : $size[1];
                    break;
                }
            }
        }
        return new Look($title, $intro, $columns, $styles, $header, $icon, $logo, $logoWidth, $logoHeight, $showTitle);
    }

    /**
     * The file of a look to serve, with its type; null for a name that is not one of the look's files, a key that is not
     * valid, or a file that is not there. There is no fallback here: the address names the folder that has the file.
     *
     * @return array{path: string, type: string}|null
     */
    public function file(string $engine, ?string $game, string $name): ?array
    {
        $dir = $this->directory($engine, $game);
        if ($dir === null || !isset(self::TYPES[$name])) {
            return null;
        }
        $path = realpath($dir . '/' . $name);
        $root = realpath($this->root);
        if ($path === false || $root === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            return null;
        }
        return ['path' => $path, 'type' => self::TYPES[$name]];
    }

    /** The folder of an engine or game look, or null when the keys are not valid or there is no folder. */
    private function directory(string $engine, ?string $game): ?string
    {
        foreach ([$engine, $game] as $key) {
            if ($key !== null && preg_match(ListingValidator::KEY_PATTERN, $key) !== 1) {
                return null;
            }
        }
        $dir = $this->root . '/' . $engine . ($game === null ? '' : '/' . $game);
        return is_dir($dir) ? $dir : null;
    }

    private function picture(string $dir, string $stem, string $prefix): ?string
    {
        foreach (['png', 'jpg', 'webp'] as $extension) {
            if (is_file("{$dir}/{$stem}.{$extension}")) {
                return "{$prefix}{$stem}.{$extension}?v=" . (int) filemtime("{$dir}/{$stem}.{$extension}");
            }
        }
        return null;
    }

    /**
     * What look.json says, for the parts that are valid; a file that is missing, too big, not JSON or not an object
     * gives nothing, and so does a part with the wrong type.
     *
     * @return array{title?: string, intro?: string, columns?: list<array{key: string, label: string}>, show_title?: bool}
     */
    private function data(string $dir): array
    {
        $file = $dir . '/look.json';
        if (!is_file($file) || filesize($file) > 16384) {
            return [];
        }
        $json = json_decode((string) file_get_contents($file), true);
        if (!is_array($json)) {
            return [];
        }
        $out = [];
        $title = $json['title'] ?? null;
        if (is_string($title) && $title !== '' && mb_strlen($title, 'UTF-8') <= 80) {
            $out['title'] = $title;
        }
        $intro = $json['intro'] ?? null;
        if (is_string($intro) && $intro !== '' && mb_strlen($intro, 'UTF-8') <= 1000) {
            $out['intro'] = $intro;
        }
        if (is_bool($json['show_title'] ?? null)) {
            $out['show_title'] = $json['show_title'];
        }
        $columns = $this->columns($json['columns'] ?? null);
        if ($columns !== []) {
            $out['columns'] = $columns;
        }
        return $out;
    }

    /** @return list<array{key: string, label: string}> */
    private function columns(mixed $value): array
    {
        $columns = [];
        foreach (is_array($value) ? $value : [] as $column) {
            $key = is_array($column) ? ($column['key'] ?? null) : null;
            $label = is_array($column) ? ($column['label'] ?? null) : null;
            if (is_string($key) && in_array($key, self::COLUMNS, true) && is_string($label) && $label !== '' && mb_strlen($label, 'UTF-8') <= 40) {
                $columns[] = ['key' => $key, 'label' => $label];
            }
        }
        return $columns;
    }
}
