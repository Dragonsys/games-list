<?php

declare(strict_types=1);

namespace GamesList\Icon;

/**
 * The icon files: one PNG for each game, in one folder (storage/icons), named by a hash of the game's address so the
 * name says nothing a game controls. A file is written to a temporary name and renamed, so a reader never sees half a
 * file and an update overwrites in one step.
 */
final class IconStore
{
    public function __construct(private readonly string $dir)
    {
    }

    /** The first 32 hex digits of the SHA-256 of the game's address: the file's name without `.png`. */
    public static function name(string $gameUrl): string
    {
        return substr(hash('sha256', $gameUrl), 0, 32);
    }

    /** True for a file name the list serves: 32 lower-case hex digits and `.png`, nothing else. */
    public static function isFileName(string $file): bool
    {
        return preg_match('/^[0-9a-f]{32}\.png$/D', $file) === 1;
    }

    /** @throws IconProblem when the folder or file cannot be written */
    public function write(string $gameUrl, string $png): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new IconProblem('The icon folder cannot be created.');
        }
        $temporary = @tempnam($this->dir, 'tmp');
        if ($temporary === false) {
            throw new IconProblem('The icon folder is not writable.');
        }
        if (@file_put_contents($temporary, $png) !== strlen($png)) {
            @unlink($temporary);
            throw new IconProblem('The icon file cannot be written.');
        }
        @chmod($temporary, 0640); // only the site's own user reads it (the app serves icons)
        if (!@rename($temporary, $this->path($gameUrl))) {
            @unlink($temporary);
            throw new IconProblem('The icon file cannot be put in place.');
        }
    }

    public function has(string $gameUrl): bool
    {
        return is_file($this->path($gameUrl));
    }

    public function delete(string $gameUrl): void
    {
        $path = $this->path($gameUrl);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** The file's bytes by its name (`<32 hex>.png`), or null for any other name or a missing file. */
    public function read(string $file): ?string
    {
        if (!self::isFileName($file)) {
            return null;
        }
        $bytes = is_file($this->dir . '/' . $file) ? @file_get_contents($this->dir . '/' . $file) : false;
        return $bytes === false ? null : $bytes;
    }

    private function path(string $gameUrl): string
    {
        return $this->dir . '/' . self::name($gameUrl) . '.png';
    }
}
