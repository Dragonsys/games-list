<?php

declare(strict_types=1);

namespace GamesList\Net;

use Closure;
use GamesList\Listing\ListingProblem;

/**
 * Decides which addresses the list will read: https on the standard port with no sign-in details, to a host that
 * resolves only to public addresses. Anything else is refused with a reason the admin can act on.
 */
final class AddressGuard
{
    public const int MAX_LENGTH = 255;

    /** IPv4 ranges that are not public: this network, private, shared, loopback, link-local, documentation, benchmarking, multicast, reserved. */
    private const array BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4',
    ];

    /**
     * IPv6 is allowed only inside the global unicast block 2000::/3, minus these ranges. That refuses loopback,
     * unspecified, link-local, unique-local, multicast, IPv4-mapped (::ffff:0:0/96) and NAT64 addresses by default.
     */
    private const array BLOCKED_V6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

    /** @var Closure(string): list<string> */
    private readonly Closure $resolver;

    /** @param (Closure(string): list<string>)|null $resolver Finds a host's addresses; the system's DNS when null. */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? self::dns(...);
    }

    /** The game's address as the list keeps it, or a problem when the list will not read it. */
    public function normalize(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            throw new ListingProblem('No game address was given.');
        }
        if (strlen($input) > self::MAX_LENGTH) {
            throw new ListingProblem('The address is longer than ' . self::MAX_LENGTH . ' characters.');
        }
        if (preg_match('/[\x00-\x20\x7F-\xFF\\\\]/', $input) === 1) {
            throw new ListingProblem('The address has spaces or characters other than plain ASCII (write a host name with non-ASCII letters in its xn-- form).');
        }
        if (stripos($input, 'https://') !== 0) {
            throw new ListingProblem('Only https addresses are read.');
        }
        $parts = parse_url($input);
        if ($parts === false || !isset($parts['host']) || $parts['host'] === '') {
            throw new ListingProblem('That is not a valid address.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ListingProblem('An address with a user name or password is not read.');
        }
        if (str_contains($input, '?') || str_contains($input, '#')) {
            throw new ListingProblem('The address must have no query and no fragment.');
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            throw new ListingProblem('Only the standard port (443) is read.');
        }
        $host = strtolower($parts['host']);
        $this->checkHost($host);

        $path = $parts['path'] ?? '';
        if (str_ends_with($path, '/')) {
            $path = substr($path, 0, -1);
        }
        if ($path !== '' && (preg_match('#^(/[A-Za-z0-9._~-]+)+$#D', $path) !== 1 || preg_match('#/\.+(/|$)#', $path) === 1)) {
            throw new ListingProblem('The address has a path the list does not read (letters, digits and . _ ~ - only, no . or .. parts).');
        }
        return 'https://' . $host . $path;
    }

    /** The bare host of a normalised address (an IPv6 literal without its brackets). */
    public function hostOf(string $address): string
    {
        $host = parse_url($address, PHP_URL_HOST);
        return is_string($host) ? trim($host, '[]') : '';
    }

    /**
     * Finds the host's addresses and refuses it unless every one is public. The reader connects to these addresses
     * only, so a host that answers differently on the second lookup cannot send the list somewhere else.
     *
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($addresses === []) {
            throw new ListingProblem("The host name {$host} does not resolve to an address.");
        }
        foreach ($addresses as $ip) {
            if (!self::allowed($ip)) {
                throw new ListingProblem("{$host} points to {$ip}, a private, local or reserved network address; the list reads only public hosts.");
            }
        }
        return array_values(array_unique($addresses));
    }

    /** True for a public address (IPv4 or IPv6). */
    public static function allowed(string $ip): bool
    {
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return false;
        }
        if (strlen($binary) === 4) {
            return !self::inAny($binary, self::BLOCKED_V4);
        }
        return self::inAny($binary, ['2000::/3']) && !self::inAny($binary, self::BLOCKED_V6);
    }

    /** @return list<string> */
    public static function dns(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records === false ? [] : $records as $record) {
            foreach (['ip', 'ipv6'] as $field) {
                if (isset($record[$field]) && is_string($record[$field])) {
                    $addresses[] = $record[$field];
                }
            }
        }
        return $addresses;
    }

    private function checkHost(string $host): void
    {
        if (str_starts_with($host, '[')) {
            if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                throw new ListingProblem('That is not a valid address.');
            }
            return;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return;
        }
        // A host name has at least two labels and a last label with a letter in it: that leaves out the odd number
        // forms of an IP address (`2130706433`, `127.1`, `0x7f.1`) and single names such as `localhost`.
        $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
        if (strlen($host) > 253 || preg_match("/^({$label}\\.)+{$label}\$/D", $host) !== 1 || preg_match('/[a-z]/', substr($host, (int) strrpos($host, '.'))) !== 1) {
            throw new ListingProblem('That is not a host name the list reads (it needs a full name such as game.example.org).');
        }
    }

    /** @param list<string> $cidrs */
    private static function inAny(string $binary, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            [$network, $bits] = explode('/', $cidr);
            $networkBinary = inet_pton($network);
            if ($networkBinary === false || strlen($networkBinary) !== strlen($binary)) {
                continue;
            }
            $bits = (int) $bits;
            $whole = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($binary, 0, $whole) !== substr($networkBinary, 0, $whole)) {
                continue;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ($rest === 0 || (ord($binary[$whole]) & $mask) === (ord($networkBinary[$whole]) & $mask)) {
                return true;
            }
        }
        return false;
    }
}
