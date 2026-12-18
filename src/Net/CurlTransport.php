<?php

declare(strict_types=1);

namespace GamesList\Net;

/** Reads an address with curl: https only, no redirect, a time limit, a size limit, and the pinned address. */
final class CurlTransport implements Transport
{
    public function __construct(
        private readonly int $timeout,
        private readonly int $maxBytes,
        private readonly string $userAgent,
    ) {
    }

    public function get(string $url, string $host, array $addresses): HttpResponse
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return new HttpResponse(0, '', '', 'curl could not start');
        }
        $body = new BodyBuffer($this->maxBytes);
        $contentType = '';
        // host:443:address,address pins the connection to the addresses the list has checked (DNS rebinding).
        $pinned = array_map(static fn(string $ip): string => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $addresses);
        curl_setopt_array($curl, [
            CURLOPT_HTTPGET => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_REDIR_PROTOCOLS_STR => 'https',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_MAXFILESIZE => $this->maxBytes,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_RESOLVE => [$host . ':443:' . implode(',', $pinned)],
            CURLOPT_WRITEFUNCTION => static fn(\CurlHandle $c, string $chunk): int => $body->append($chunk),
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $c, string $line) use (&$contentType): int {
                if (stripos($line, 'HTTP/') === 0) {
                    $contentType = '';   // a new response (after an interim one): start again
                } elseif (stripos($line, 'content-type:') === 0) {
                    $contentType = trim(substr($line, 13));
                }
                return strlen($line);
            },
        ]);
        curl_exec($curl);
        $errno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $message = curl_error($curl);
        unset($curl);

        $error = null;
        if ($body->exceeded() || $errno === CURLE_FILESIZE_EXCEEDED) {
            $error = HttpResponse::TOO_BIG;
        } elseif ($errno === CURLE_OPERATION_TIMEDOUT) {
            $error = HttpResponse::TIMEOUT;
        } elseif ($errno !== 0) {
            $error = $message !== '' ? $message : 'curl error ' . $errno;
        }
        return new HttpResponse($status, $contentType, $body->contents(), $error);
    }
}
