<?php

declare(strict_types=1);

namespace GamesList\Http;

/** One request, with everything the app reads from it, so the app never touches the PHP globals. */
final class Request
{
    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $post
     * @param array<array-key, mixed> $cookies
     * @param array<string, string> $headers Lower-case names.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $cookies = [],
        public readonly string $ip = '0.0.0.0',
        public readonly bool $secure = true,
        public readonly array $headers = [],
    ) {
    }

    /** @param string $ipHeader The `$_SERVER` key to read the client address from; empty for REMOTE_ADDR. */
    public static function fromGlobals(string $ipHeader = ''): self
    {
        $path = parse_url(self::server('REQUEST_URI', '/'), PHP_URL_PATH);
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (is_string($value) && str_starts_with($name, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
            }
        }
        $ip = self::server('REMOTE_ADDR', '0.0.0.0');
        if ($ipHeader !== '') {
            // Behind a trusted proxy the client is the last address the proxy appended.
            $parts = explode(',', self::server($ipHeader, ''));
            $last = trim((string) end($parts));
            $ip = filter_var($last, FILTER_VALIDATE_IP) !== false ? $last : $ip;
        }
        $https = self::server('HTTPS', '');
        return new self(
            strtoupper(self::server('REQUEST_METHOD', 'GET')),
            is_string($path) ? $path : '/',
            $_GET,
            $_POST,
            $_COOKIE,
            $ip,
            $https !== '' && strtolower($https) !== 'off',
            $headers,
        );
    }

    private static function server(string $name, string $default): string
    {
        $value = $_SERVER[$name] ?? null;
        return is_string($value) ? $value : $default;
    }

    /**
     * The parts of the path between slashes (none for `/`); null for a path with an empty part.
     *
     * @return list<string>|null
     */
    public function segments(): ?array
    {
        $path = trim($this->path, '/');
        if ($path === '') {
            return [];
        }
        $segments = explode('/', $path);
        return in_array('', $segments, true) ? null : $segments;
    }

    public function isRead(): bool
    {
        return $this->method === 'GET' || $this->method === 'HEAD';
    }

    /** A query value that is plain text (not an array), or null. */
    public function param(string $name): ?string
    {
        $value = $this->query[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function field(string $name): ?string
    {
        $value = $this->post[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
