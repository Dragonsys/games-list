<?php

declare(strict_types=1);

namespace GamesList\Wiki;

/**
 * Sends the wiki bot's requests to one https address with curl. Cookies are kept in memory for as long as the object
 * lives, which is what carries the sign-in from one request to the next. Redirects are not followed.
 */
final class CurlHttp
{
    private const string USER_AGENT = 'games-list-wiki-bot/1.0 (+https://github.com/Dragonsys/games-list)';

    private ?\CurlHandle $curl = null;

    /** @var non-empty-string */
    private readonly string $api;

    public function __construct(string $api, private readonly int $timeout = 60)
    {
        if ($api === '') {
            throw new BotProblem('The wiki API address is empty.');
        }
        $this->api = $api;
    }

    /**
     * @param array<string, mixed> $fields a CURLFile among them sends the request as multipart
     * @return string the answer's body
     */
    public function __invoke(string $method, array $fields): string
    {
        $curl = $this->curl ??= $this->open();
        $url = $this->api;
        if ($method === 'GET') {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($fields);
            curl_setopt($curl, CURLOPT_HTTPGET, true);
        } else {
            $hasFile = array_filter($fields, static fn(mixed $value): bool => $value instanceof \CURLFile) !== [];
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $hasFile ? $fields : http_build_query($fields));
        }
        curl_setopt($curl, CURLOPT_URL, $url);
        $body = curl_exec($curl);
        if ($body === false || !is_string($body)) {
            throw new BotProblem('The wiki could not be reached: ' . curl_error($curl));
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200) {
            throw new BotProblem('The wiki answered with HTTP status ' . $status . '.');
        }
        return $body;
    }

    private function open(): \CurlHandle
    {
        $curl = curl_init();
        if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            curl_setopt_array($curl, [\constant('CURLOPT_PROTOCOLS_STR') => 'https', \constant('CURLOPT_REDIR_PROTOCOLS_STR') => 'https']);
        } else {
            curl_setopt_array($curl, [\constant('CURLOPT_PROTOCOLS') => CURLPROTO_HTTPS, \constant('CURLOPT_REDIR_PROTOCOLS') => CURLPROTO_HTTPS]);
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_COOKIEFILE => '',   // turns the cookie engine on without a file
            CURLOPT_ENCODING => '',
        ]);
        return $curl;
    }
}
