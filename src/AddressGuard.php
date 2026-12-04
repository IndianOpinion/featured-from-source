<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromSource;

/**
 * Our own safe-address check, run on every hop next to the core one.
 *
 * The core check only refuses a few IPv4 private ranges, so it lets
 * link-local (cloud metadata at 169.254.169.254), shared address space and
 * other reserved ranges through. This resolves the host itself (A and AAAA),
 * refuses the request when any address is not public, and hands back the
 * addresses so the connection can be pinned to one of them (no second
 * lookup that a rebinding DNS server could answer differently).
 */
final class AddressGuard
{
    /** @var (callable(string): list<string>)|null */
    private static $resolver = null;

    /**
     * IPv4 ranges that are never public, as [network, prefix length].
     */
    private const REFUSED_V4 = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /**
     * IPv6 ranges that are never public, as [network, prefix length].
     * 2002::/16 is 6to4 and 2001::/23 holds Teredo; both can wrap any IPv4
     * address, so they are refused whole.
     */
    private const REFUSED_V6 = [
        ['::', 128],
        ['::1', 128],
        ['64:ff9b:1::', 48],
        ['100::', 64],
        ['2001::', 23],
        ['2001:db8::', 32],
        ['2002::', 16],
        ['3fff::', 20],
        ['5f00::', 16],
        ['fc00::', 7],
        ['fe80::', 10],
        ['fec0::', 10],
        ['ff00::', 8],
    ];

    /**
     * IPv6 ranges whose last four bytes are an IPv4 address, checked
     * against the IPv4 table: IPv4-mapped, IPv4-compatible and NAT64.
     */
    private const EMBEDDED_V4 = [
        ['::ffff:0:0', 96],
        ['::', 96],
        ['64:ff9b::', 96],
    ];

    /**
     * Replace the resolver (tests, or a site with its own DNS policy).
     * Null restores the system resolver.
     *
     * @param (callable(string): list<string>)|null $resolver
     */
    public static function setResolver(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * The host's addresses when every one is public, else null. An IP
     * literal is checked as it is; a name that does not resolve is refused.
     *
     * @return list<string>|null
     */
    public static function publicAddresses(string $host): ?array
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        if ($host === '') {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } elseif (self::endsInNumber($host)) {
            return null;
        } else {
            $addresses = self::$resolver !== null ? (self::$resolver)($host) : self::resolve($host);
        }
        if ($addresses === []) {
            return null;
        }
        foreach ($addresses as $ip) {
            if (!self::isPublic($ip)) {
                return null;
            }
        }
        return array_values($addresses);
    }

    /**
     * Whether the host's last label is a number (digits, or 0x and hex
     * digits). cURL and browsers read such a host as an IPv4 address in one
     * of its other spellings (hex, octal, one integer, fewer than four
     * parts), so a resolver's answer for it is not where the request would
     * go. Dotted decimal is matched as an IP literal before this; every
     * other numeric spelling is refused.
     */
    private static function endsInNumber(string $host): bool
    {
        $labels = explode('.', rtrim($host, '.'));
        return preg_match('/^(?:[0-9]+|0x[0-9a-f]*)$/i', (string) end($labels)) === 1;
    }

    /**
     * True only for a valid IP literal outside every refused range. The
     * ranges are explicit tables matched on the packed bytes, so the answer
     * does not depend on the PHP version.
     */
    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $packed = inet_pton($ip);
        if (!is_string($packed)) {
            return false;
        }
        if (strlen($packed) === 4) {
            return !self::inAny($packed, self::REFUSED_V4);
        }
        if (strlen($packed) !== 16) {
            return false;
        }
        if (self::inAny($packed, self::REFUSED_V6)) {
            return false;
        }
        if (self::inAny($packed, self::EMBEDDED_V4)) {
            return !self::inAny(substr($packed, 12), self::REFUSED_V4);
        }
        return true;
    }

    /**
     * Whether the packed address falls in any [network, prefix length] range
     * of its own family.
     *
     * @param list<array{string, int}> $ranges
     */
    private static function inAny(string $packed, array $ranges): bool
    {
        foreach ($ranges as [$network, $bits]) {
            $base = inet_pton($network);
            if (!is_string($base) || strlen($base) !== strlen($packed)) {
                continue;
            }
            $whole = intdiv($bits, 8);
            if (substr($packed, 0, $whole) !== substr($base, 0, $whole)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xff << (8 - $rest)) & 0xff;
            if ((ord($packed[$whole]) & $mask) === (ord($base[$whole]) & $mask)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        $addresses = [];
        $v4 = gethostbynamel($host);
        if (is_array($v4)) {
            $addresses = $v4;
        }
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            foreach (is_array($records) ? $records : [] as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }
        return array_values(array_unique($addresses));
    }
}
