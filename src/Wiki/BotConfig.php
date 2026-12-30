<?php

declare(strict_types=1);

namespace GamesList\Wiki;

/**
 * One bot account's sign-in details, read from an INI file named after the bot (`<dir>/<name>.ini`) with the keys
 * `user` (the bot password's login name, such as `Logd@sessions`) and `password`. The password is never part of an
 * error message or of a dump of the object; the only way to get it out is password().
 */
final class BotConfig
{
    public const string DEFAULT_API = 'https://games.dragonsys.org/wiki/api.php';
    public const string DEFAULT_FOLDER = '.wiki';

    /**
     * The passwords, kept outside the objects so that print_r(), var_dump() and var_export() of a config show none.
     *
     * @var \WeakMap<self, string>|null
     */
    private static ?\WeakMap $vault = null;

    private function __construct(
        public readonly string $user,
        string $password,
        public readonly string $api,
    ) {
        self::$vault ??= new \WeakMap();
        self::$vault[$this] = $password;
    }

    public function password(): string
    {
        return self::$vault[$this] ?? '';
    }

    /** The text with the password (and the way a form or an address would spell it) blanked out. */
    public function redact(string $text): string
    {
        return self::redactSecret($text, $this->password());
    }

    public static function redactSecret(string $text, string $secret): string
    {
        if ($secret === '') {
            return $text;
        }
        foreach (array_unique([$secret, urlencode($secret), rawurlencode($secret), htmlspecialchars($secret), json_encode($secret, JSON_UNESCAPED_SLASHES) ?: $secret]) as $spelling) {
            $text = str_replace($spelling, '[password hidden]', $text);
        }
        return $text;
    }

    /** The folder that holds the bots' INI files: the option, else WIKI_BOTS_DIR, else .wiki in the home folder. */
    public static function resolveDir(?string $option, ?string $environment, ?string $home): string
    {
        foreach ([$option, $environment] as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                return self::trimEnd($candidate);
            }
        }
        if ($home === null || $home === '') {
            throw new BotProblem('There is no folder for the bots\' files: pass --config-dir, set WIKI_BOTS_DIR, or set HOME.', BotProblem::USAGE);
        }
        return self::trimEnd($home) . '/' . self::DEFAULT_FOLDER;
    }

    /** The API address: the option, else WIKI_API, else the site's own. Only an https address without a login in it is accepted. */
    public static function resolveApi(?string $option, ?string $environment): string
    {
        $address = $option !== null && $option !== '' ? $option : ($environment !== null && $environment !== '' ? $environment : self::DEFAULT_API);
        $parts = parse_url($address);
        $ok = $parts !== false
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment'])
            && preg_match('/[\s\x00-\x1f]/', $address) !== 1;
        if (!$ok) {
            throw new BotProblem('The wiki API address must be a plain https address, such as ' . self::DEFAULT_API . '.', BotProblem::USAGE);
        }
        return $address;
    }

    /** A bot's name is a file name, so it may not reach outside the folder. */
    public static function checkName(string $name): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $name) !== 1) {
            throw new BotProblem('A bot name may hold only letters, digits, dots, dashes and underscores, and starts with a letter or digit.', BotProblem::USAGE);
        }
    }

    /**
     * Whether a file's mode is too open to hold a password. It matters only where modes mean something: not on Windows,
     * and not under /mnt/ in WSL, where every file reports 0777.
     */
    public static function modeTooOpen(string $path, int $mode, string $os = PHP_OS_FAMILY): bool
    {
        if ($os === 'Windows' || str_starts_with($path, '/mnt/')) {
            return false;
        }
        return ($mode & 0077) !== 0;
    }

    public static function load(string $dir, string $name, ?string $api = null): self
    {
        self::checkName($name);
        $path = $dir . '/' . $name . '.ini';
        if (!is_file($path)) {
            throw new BotProblem('There is no file for the bot "' . $name . '" at ' . $path . '. See "Bot accounts for the sessions" in docs/WIKI.md.');
        }
        if (!is_readable($path)) {
            throw new BotProblem('The file ' . $path . ' cannot be read by this user.');
        }
        $mode = fileperms($path);
        if ($mode !== false && self::modeTooOpen($path, $mode)) {
            throw new BotProblem(sprintf('The file %s is readable by other users (mode %04o). Restrict it first, for example with: chmod 600 %s', $path, $mode & 0777, $path));
        }
        $text = file_get_contents($path);
        if ($text === false) {
            throw new BotProblem('The file ' . $path . ' could not be read.');
        }
        $values = self::parse($text, $path);
        foreach (['user', 'password'] as $key) {
            if (!isset($values[$key]) || $values[$key] === '') {
                throw new BotProblem('The file ' . $path . ' has no "' . $key . '" setting.');
            }
        }
        return new self($values['user'], $values['password'], $api ?? self::DEFAULT_API);
    }

    /**
     * Reads the `key = value` lines of an INI file. A line is never quoted back in an error, because it may be the
     * password's line. Values are taken as they are, except that one pair of matching quotes around a value is removed.
     *
     * @return array<string, string>
     */
    public static function parse(string $text, string $path = 'the file'): array
    {
        $values = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $number => $line) {
            $line = trim($line);
            if ($number === 0) {
                $line = ltrim($line, "\u{FEFF}");
            }
            if ($line === '' || $line[0] === ';' || $line[0] === '#' || ($line[0] === '[' && str_ends_with($line, ']'))) {
                continue;
            }
            $at = strpos($line, '=');
            if ($at === false) {
                throw new BotProblem('Line ' . ($number + 1) . ' of ' . $path . ' is not written as key = value.');
            }
            $key = strtolower(trim(substr($line, 0, $at)));
            $value = trim(substr($line, $at + 1));
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[0] === $value[strlen($value) - 1]) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }
        return $values;
    }

    private static function trimEnd(string $path): string
    {
        $trimmed = rtrim($path, '/\\');
        return $trimmed === '' ? $path : $trimmed;
    }
}
