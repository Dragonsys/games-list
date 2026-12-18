<?php

declare(strict_types=1);

use GamesList\Listing\ListingProblem;
use GamesList\Net\AddressGuard;

final class AddressGuardTest extends TestCase
{
    public function testItNormalisesAnAddress(): void
    {
        $guard = new AddressGuard();
        $this->assertSame('https://game.example.org', $guard->normalize('https://game.example.org'), 'plain');
        $this->assertSame('https://game.example.org', $guard->normalize('  HTTPS://Game.Example.ORG/  '), 'case, spaces and a closing slash');
        $this->assertSame('https://game.example.org', $guard->normalize('https://game.example.org:443'), 'the standard port');
        $this->assertSame('https://example.org/game', $guard->normalize('https://example.org/game/'), 'a sub-folder');
        $this->assertSame('https://example.org/my-game_2.0/x~y', $guard->normalize('https://example.org/my-game_2.0/x~y'), 'path characters');
        $this->assertSame('https://xn--mnchen-3ya.example', $guard->normalize('https://xn--mnchen-3ya.example'), 'punycode');
    }

    public function testItRefusesAddressesItWillNotRead(): void
    {
        $guard = new AddressGuard();
        $cases = [
            'empty' => ['', 'No game address'],
            'http' => ['http://game.example.org', 'Only https'],
            'no scheme' => ['game.example.org', 'Only https'],
            'ftp' => ['ftp://game.example.org', 'Only https'],
            'userinfo' => ['https://user:pass@game.example.org', 'user name or password'],
            'user only' => ['https://user@game.example.org', 'user name or password'],
            'port' => ['https://game.example.org:8443', 'standard port'],
            'port 80' => ['https://game.example.org:80', 'standard port'],
            'query' => ['https://game.example.org/?a=1', 'no query'],
            'empty query' => ['https://game.example.org?', 'no query'],
            'fragment' => ['https://game.example.org/#x', 'no query'],
            'space' => ['https://game.example.org/a b', 'spaces'],
            'non-ASCII host' => ['https://m' . "\xC3\xBC" . 'nchen.example', 'ASCII'],
            'backslash' => ['https://game.example.org\\x', 'ASCII'],
            'single label' => ['https://localhost', 'not a host name'],
            'localhost.localdomain' => ['https://intranet', 'not a host name'],
            'decimal ip' => ['https://2130706433', 'not a host name'],
            'short ip' => ['https://127.1', 'not a host name'],
            'hex ip' => ['https://0x7f.1', 'not a host name'],
            'trailing dot' => ['https://game.example.org.', 'not a host name'],
            'underscore' => ['https://my_game.example.org', 'not a host name'],
            'dot dot path' => ['https://example.org/a/../b', 'path'],
            'dot path' => ['https://example.org/./a', 'path'],
            'double slash' => ['https://example.org//a', 'path'],
            'encoded path' => ['https://example.org/a%2fb', 'path'],
            'bad ipv6' => ['https://[not-an-ip]', 'valid address'],
            'no host' => ['https://', 'valid address'],
            'too long' => ['https://example.org/' . str_repeat('a', 250), 'longer than'],
        ];
        foreach ($cases as $label => [$input, $fragment]) {
            $this->assertThrows(static fn() => $guard->normalize($input), ListingProblem::class, $fragment, $label);
        }
    }

    public function testItKnowsWhichAddressesArePublic(): void
    {
        $private = ['0.0.0.0', '0.1.2.3', '10.0.0.1', '10.255.255.255', '100.64.0.1', '100.127.255.255', '127.0.0.1', '127.255.255.254',
            '169.254.169.254', '172.16.0.1', '172.31.255.255', '192.0.0.1', '192.0.2.1', '192.168.0.1', '192.168.255.255',
            '198.18.0.1', '198.19.255.255', '198.51.100.7', '203.0.113.9', '224.0.0.1', '239.255.255.255', '240.0.0.1', '255.255.255.255',
            '::', '::1', 'fe80::1', 'febf::1', 'fc00::1', 'fd12:3456::1', 'ff02::1', 'ff00::', '::ffff:127.0.0.1', '::ffff:10.0.0.1',
            '::ffff:8.8.8.8', '::127.0.0.1', '64:ff9b::7f00:1', '2001:db8::1', '2001:0:4136:e378:8000:63bf:3fff:fdd2', '2002:7f00:1::',
            '2001:2::1', '3fff::1', 'fec0::1', '100::1', 'not-an-ip', '', '1.2.3', '1.2.3.4.5', '999.1.1.1'];
        foreach ($private as $ip) {
            $this->assertSame(false, AddressGuard::allowed($ip), $ip . ' is refused');
        }
        $public = ['8.8.8.8', '1.1.1.1', '93.184.216.34', '172.15.255.255', '172.32.0.1', '100.63.255.255', '100.128.0.1', '192.169.0.1',
            '198.17.255.255', '198.20.0.1', '223.255.255.255', '11.0.0.1', '126.255.255.255', '128.0.0.1', '169.253.0.1', '169.255.0.1',
            '2606:4700:4700::1111', '2a00:1450:4001::1', '2001:4860:4860::8888', '2400:cb00::1', '2001:200::1'];
        foreach ($public as $ip) {
            $this->assertSame(true, AddressGuard::allowed($ip), $ip . ' is read');
        }
    }

    public function testItRefusesAHostThatPointsAnywherePrivate(): void
    {
        $answers = [
            'private.example.org' => ['10.0.0.5'],
            'loopback.example.org' => ['127.0.0.1'],
            'metadata.example.org' => ['169.254.169.254'],
            'mapped.example.org' => ['::ffff:127.0.0.1'],
            'v6loop.example.org' => ['::1'],
            'mixed.example.org' => ['93.184.216.34', '192.168.1.1'],
            'mixed6.example.org' => ['2606:4700:4700::1111', 'fe80::1'],
            'none.example.org' => [],
            'ok.example.org' => ['93.184.216.34', '2606:4700:4700::1111', '93.184.216.34'],
        ];
        $guard = new AddressGuard(static fn(string $host): array => $answers[$host] ?? []);
        foreach (['private', 'loopback', 'metadata', 'mapped', 'v6loop', 'mixed', 'mixed6'] as $name) {
            $this->assertThrows(static fn() => $guard->resolve($name . '.example.org'), ListingProblem::class, 'private, local or reserved', $name);
        }
        $this->assertThrows(static fn() => $guard->resolve('none.example.org'), ListingProblem::class, 'does not resolve', 'no address');
        $this->assertSame(['93.184.216.34', '2606:4700:4700::1111'], $guard->resolve('ok.example.org'), 'public answers, once each');
    }

    public function testItChecksAnAddressWrittenAsAnIpToo(): void
    {
        $guard = new AddressGuard(static fn(): array => ['1.2.3.4']);
        $this->assertSame('https://127.0.0.1', $guard->normalize('https://127.0.0.1'), 'an IPv4 literal is a valid shape');
        $this->assertThrows(static fn() => $guard->resolve('127.0.0.1'), ListingProblem::class, 'private', 'loopback literal');
        $this->assertThrows(static fn() => $guard->resolve('::1'), ListingProblem::class, 'private', 'IPv6 loopback literal');
        $this->assertThrows(static fn() => $guard->resolve('::ffff:192.168.0.1'), ListingProblem::class, 'private', 'mapped literal');
        $this->assertSame(['8.8.8.8'], $guard->resolve('8.8.8.8'), 'a public literal');
        $this->assertSame('::1', $guard->hostOf('https://[::1]'), 'the host of an IPv6 address has no brackets');
        $this->assertSame('game.example.org', $guard->hostOf('https://game.example.org/x'), 'the host of a name');
    }
}
