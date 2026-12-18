<?php

declare(strict_types=1);

namespace GamesList\Web;

use GamesList\Http\Request;

/**
 * The token that protects the join form: a random value in a cookie (set only on the page that has the form) and in the
 * form; a post is accepted only when both agree. No session is started.
 */
final class Csrf
{
    public const string COOKIE = 'gl_csrf';
    private const string FORMAT = '/^[a-f0-9]{32}$/D';

    /**
     * The token for a form: the visitor's own, or a new one (`isNew`, which must be sent as a cookie).
     *
     * @return array{token: string, isNew: bool}
     */
    public static function token(Request $request): array
    {
        $existing = $request->cookie(self::COOKIE);
        if ($existing !== null && preg_match(self::FORMAT, $existing) === 1) {
            return ['token' => $existing, 'isNew' => false];
        }
        return ['token' => bin2hex(random_bytes(16)), 'isNew' => true];
    }

    public static function valid(Request $request): bool
    {
        $cookie = $request->cookie(self::COOKIE);
        $field = $request->field('csrf');
        return $cookie !== null && $field !== null && preg_match(self::FORMAT, $cookie) === 1 && hash_equals($cookie, $field);
    }

    public static function cookie(string $token, bool $secure): string
    {
        return self::COOKIE . '=' . $token . '; Path=/join; Max-Age=3600; HttpOnly; SameSite=Strict' . ($secure ? '; Secure' : '');
    }
}
