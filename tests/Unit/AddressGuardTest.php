<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromSource\Tests\Unit;

use IndianOpinion\FeaturedFromSource\AddressGuard;
use PHPUnit\Framework\TestCase;

/**
 * Case 23 and section 8: the safe-address check on our side of the core one.
 */
final class AddressGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        AddressGuard::setResolver(null);
        parent::tearDown();
    }

    public function testRefusesEveryNonPublicRange(): void
    {
        $refused = [
            '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '0.0.0.0',
            '169.254.169.254', '100.64.0.1', '100.127.255.254', '198.18.0.1', '192.0.0.170',
            '224.0.0.1', '240.0.0.1', '255.255.255.255',
            '::1', '::', 'fe80::1', 'fd00::1', 'fc00::1', 'ff02::1',
            '::ffff:127.0.0.1', '::ffff:169.254.169.254', '::ffff:a9fe:a9fe', '64:ff9b::a9fe:a9fe', '::10.0.0.1',
        ];
        foreach ($refused as $ip) {
            self::assertFalse(AddressGuard::isPublic($ip), $ip);
        }
        foreach (['93.184.216.34', '8.8.8.8', '100.128.0.1', '2606:2800:220:1:248:1893:25c8:1946', '::ffff:8.8.8.8'] as $ip) {
            self::assertTrue(AddressGuard::isPublic($ip), $ip);
        }
        self::assertFalse(AddressGuard::isPublic('not-an-ip'));
    }

    public function testRefusesEachTableRangeAtItsEdges(): void
    {
        $refused = [
            // IPv4, first and last address of each range.
            '0.0.0.0', '0.255.255.255',
            '10.0.0.0', '10.255.255.255',
            '100.64.0.0', '100.127.255.255',
            '127.0.0.0', '127.255.255.255',
            '169.254.0.0', '169.254.255.255',
            '172.16.0.0', '172.31.255.255',
            '192.0.0.0', '192.0.0.255',
            '192.0.2.0', '192.0.2.255',
            '192.88.99.0', '192.88.99.1', '192.88.99.255',
            '192.168.0.0', '192.168.255.255',
            '198.18.0.0', '198.19.255.255',
            '198.51.100.0', '198.51.100.255',
            '203.0.113.0', '203.0.113.255',
            '224.0.0.0', '239.255.255.255',
            '240.0.0.0', '255.255.255.255',
            // IPv6.
            '::', '::1',
            '64:ff9b:1::', '64:ff9b:1:ffff:ffff:ffff:ffff:ffff',
            '100::', '100::1', '100::ffff:ffff:ffff:ffff',
            '2001::', '2001:0:1::1', '2001:1ff:ffff:ffff:ffff:ffff:ffff:ffff',
            '2001:db8::', '2001:db8::1', '2001:db8:ffff:ffff:ffff:ffff:ffff:ffff',
            '2002::', '2002:a9fe:a9fe::1', '2002:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            '3fff::', '3fff:fff:ffff:ffff:ffff:ffff:ffff:ffff',
            '5f00::', '5f00:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fc00::', 'fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fe80::', 'febf:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fec0::', 'fec0::1', 'feff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'ff00::', 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            // IPv4 carried in IPv6: mapped, compatible and NAT64.
            '::ffff:10.0.0.1', '::ffff:192.88.99.1', '::192.168.0.1', '64:ff9b::7f00:1', '64:ff9b::192.0.2.1',
        ];
        foreach ($refused as $ip) {
            self::assertFalse(AddressGuard::isPublic($ip), $ip);
        }
        $public = [
            // IPv4, the address just outside each range.
            '1.0.0.0', '9.255.255.255', '11.0.0.0',
            '100.63.255.255', '100.128.0.0',
            '126.255.255.255', '128.0.0.0',
            '169.253.255.255', '169.255.0.0',
            '172.15.255.255', '172.32.0.0',
            '191.255.255.255', '192.0.1.0', '192.0.3.0',
            '192.88.98.255', '192.88.100.0',
            '192.167.255.255', '192.169.0.0',
            '198.17.255.255', '198.20.0.0',
            '198.51.99.255', '198.51.101.0',
            '203.0.112.255', '203.0.114.0',
            '223.255.255.255',
            // IPv6, the address just outside each range.
            '64:ff9b:0:1::1', '64:ff9b:2::',
            '100:0:0:1::', 'ff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            '2001:200::', '2001:db7:ffff:ffff:ffff:ffff:ffff:ffff', '2001:db9::',
            '2001:ffff:ffff:ffff:ffff:ffff:ffff:ffff', '2003::',
            '3ffe:ffff:ffff:ffff:ffff:ffff:ffff:ffff', '3fff:1000::',
            '5eff:ffff:ffff:ffff:ffff:ffff:ffff:ffff', '5f01::',
            'fbff:ffff:ffff:ffff:ffff:ffff:ffff:ffff', 'fe00::', 'fe7f:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            // Public IPv4 carried in IPv6 stays public.
            '::ffff:8.8.8.8', '::8.8.8.8', '64:ff9b::808:808',
        ];
        foreach ($public as $ip) {
            self::assertTrue(AddressGuard::isPublic($ip), $ip);
        }
        foreach (['', '1.2.3', '256.0.0.1', '010.0.0.1', 'fe80::1%eth0', '[::1]', ':::1', 'example.com'] as $ip) {
            self::assertFalse(AddressGuard::isPublic($ip), 'not an IP literal: ' . $ip);
        }
    }

    public function testEveryResolvedAddressMustBePublic(): void
    {
        $dns = [
            'good.example' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'],
            'mixed.example' => ['93.184.216.34', '169.254.169.254'],
            'v6only.example' => ['fd12::5'],
            'nothing.example' => [],
        ];
        AddressGuard::setResolver(static fn (string $host): array => $dns[$host] ?? []);
        self::assertSame($dns['good.example'], AddressGuard::publicAddresses('good.example'));
        self::assertNull(AddressGuard::publicAddresses('mixed.example'));
        self::assertNull(AddressGuard::publicAddresses('v6only.example'));
        self::assertNull(AddressGuard::publicAddresses('nothing.example'), 'a name that does not resolve is refused');
        self::assertNull(AddressGuard::publicAddresses('[::1]'));
        self::assertNull(AddressGuard::publicAddresses('169.254.169.254'));
        self::assertSame(['8.8.8.8'], AddressGuard::publicAddresses('8.8.8.8'));
    }

    /**
     * IPv4 addresses in the other spellings cURL and browsers accept: hex,
     * octal, one integer, fewer than four parts, and mixes of those. They
     * are not IP literals to filter_var, so before the fix they went to the
     * resolver as names; a resolver that answered for them (a site's own,
     * or a search-domain wildcard) let them through, and cURL then
     * connected to the address the spelling stands for, not the answer.
     *
     * @return array<string, array{0: string}>
     */
    public static function numericHostSpellings(): array
    {
        $hosts = [
            '0x7f.0.0.1', '0x7f.0x0.0x0.0x1', '0x7f000001', '0x7f.1', '0x7f.0.1',
            '2130706433', '0177.0.0.1', '017700000001', '0177.1', '127.1', '127.0.1',
            '0xa9.0xfe.0xa9.0xfe', '0xa9fea9fe', '2852039166', '169.254.43518',
            '0x0a.0.0.1', '012.0.0.1', '10.1', '0', '0x0', '0x', '010.0.0.1', '127.000.000.001',
            // A public address in another spelling is refused too: real
            // image hosts never use these forms.
            '0x5d.0xb8.0xd8.0x22', '1572395042',
            // Numbers out of range, and a fifth part.
            '0x100.0.0.1', '4294967296', '1.2.3.4.5',
        ];
        $out = [];
        foreach ($hosts as $host) {
            $out[$host] = [$host];
        }
        return $out;
    }

    /**
     * @dataProvider numericHostSpellings
     */
    public function testRefusesIpv4InOtherSpellingsWhateverTheResolverSays(string $host): void
    {
        AddressGuard::setResolver(static fn (string $name): array => ['93.184.216.34']);
        self::assertNull(AddressGuard::publicAddresses($host));
    }

    public function testNamesThatOnlyContainDigitsStillResolve(): void
    {
        AddressGuard::setResolver(static fn (string $name): array => ['93.184.216.34']);
        foreach (['img.example.com', '123.example.com', 'cdn1.example', 'x.0x1f.example', '1e100.net'] as $host) {
            self::assertSame(['93.184.216.34'], AddressGuard::publicAddresses($host), $host);
        }
        self::assertSame(['8.8.8.8'], AddressGuard::publicAddresses('8.8.8.8'), 'dotted decimal is still checked as a literal');
        self::assertNull(AddressGuard::publicAddresses('[::ffff:7f00:1]'), 'IPv4-mapped IPv6 is still refused');
    }
}
