<?php

namespace App\Services;

use Closure;

class UrlValidator
{
    /**
     * Allowed URL schemes.
     *
     * @var list<string>
     */
    private const ALLOWED_SCHEMES = ['http', 'https'];

    /**
     * Optional custom DNS resolver for testing: fn (string $host): list<string>.
     *
     * @var (Closure(string): list<string>)|null
     */
    private readonly ?Closure $dnsResolver;

    /**
     * @param  (callable(string): list<string>)|null  $dnsResolver
     */
    public function __construct(?callable $dnsResolver = null)
    {
        $this->dnsResolver = $dnsResolver !== null ? Closure::fromCallable($dnsResolver) : null;
    }

    /**
     * Determine whether the given URL is safe to fetch (SSRF-protected).
     */
    public function isSafe(string $url): bool
    {
        return $this->validate($url) === null;
    }

    /**
     * Validate the URL and return an error message if unsafe, or null when safe.
     */
    public function validate(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return 'The URL must be a valid HTTP or HTTPS URL.';
        }

        $parsed = parse_url($url);

        if ($parsed === false || ! isset($parsed['scheme'], $parsed['host'])) {
            return 'The URL must include a valid scheme and host.';
        }

        $scheme = strtolower($parsed['scheme']);

        if (! in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            return 'Only http and https URL schemes are allowed.';
        }

        $host = strtolower(rtrim(trim($parsed['host'], '[]'), '.'));

        if ($host === '') {
            return 'The URL host is invalid.';
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return 'Localhost URLs are not allowed.';
        }

        // Literal IPv4 or IPv6 address (standard notation)
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host)
                ? null
                : 'URLs pointing to private, loopback, or reserved IP ranges are not allowed.';
        }

        // Catch obfuscated IPv4 notations (decimal integer, hex, octal, shorthand like 127.1)
        $longIp = ip2long($host);
        if ($longIp !== false) {
            $normalizedIp = long2ip($longIp);

            return $this->isPublicIp($normalizedIp)
                ? null
                : 'URLs pointing to private, loopback, or reserved IP ranges are not allowed.';
        }

        // Resolve domain names and validate every returned IP address
        $ips = $this->resolveHost($host);

        if ($ips === []) {
            return 'The URL host could not be resolved.';
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return 'The URL resolves to a private, loopback, or reserved IP address.';
            }
        }

        return null;
    }

    /**
     * Check whether an IP address is publicly routable (not private, loopback, or reserved).
     */
    public function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        // Unwrap IPv4-mapped IPv6 addresses (::ffff:a.b.c.d)
        if (strlen($packed) === 16 && str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
            $mappedIpv4 = inet_ntop(substr($packed, 12, 4));

            return $mappedIpv4 !== false && $this->isPublicIp($mappedIpv4);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Explicitly reject RFC 6598 Shared Address Space (CGNAT: 100.64.0.0/10)
        if (strlen($packed) === 4) {
            $long = ip2long($ip);
            if ($long !== false && ($long & 0xFFC00000) === 0x64400000) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve a hostname into all associated IPv4 and IPv6 addresses.
     *
     * @return list<string>
     */
    protected function resolveHost(string $host): array
    {
        if ($this->dnsResolver !== null) {
            return ($this->dnsResolver)($host);
        }

        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        // Also check OS resolver (/etc/hosts + NSS) for IPv4
        $ipv4List = @gethostbynamel($host);
        if (is_array($ipv4List)) {
            foreach ($ipv4List as $ip) {
                if (is_string($ip)) {
                    $ips[] = $ip;
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
