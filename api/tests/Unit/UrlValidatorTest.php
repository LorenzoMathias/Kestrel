<?php

namespace Tests\Unit;

use App\Services\UrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlValidatorTest extends TestCase
{
    private UrlValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $dnsMap = [
            'example.com' => ['93.184.216.34'],
            'ipv6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'],
            'private.example.test' => ['10.0.0.15'],
            'loopback.example.test' => ['127.0.0.1'],
            'ipv6-loopback.example.test' => ['::1'],
            'dual-homed.example.test' => ['93.184.216.34', '192.168.0.10'],
            'metadata.example.test' => ['169.254.169.254'],
        ];

        $this->validator = new UrlValidator(
            fn (string $host): array => $dnsMap[$host] ?? [],
        );
    }

    #[DataProvider('safeUrlsProvider')]
    public function test_allows_safe_public_urls(string $url): void
    {
        $this->assertTrue($this->validator->isSafe($url), "Expected URL to be safe: {$url}");
        $this->assertNull($this->validator->validate($url));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function safeUrlsProvider(): array
    {
        return [
            'https public domain' => ['https://example.com/pricing'],
            'http public domain with port and query' => ['http://example.com:8080/status?foo=bar'],
            'public IPv6 domain' => ['https://ipv6.example.com/'],
            'public literal IPv4' => ['https://93.184.216.34/page'],
            'public literal IPv6' => ['https://[2606:2800:220:1:248:1893:25c8:1946]/'],
        ];
    }

    #[DataProvider('unsafeUrlsProvider')]
    public function test_blocks_unsafe_ssrf_urls(string $url): void
    {
        $this->assertFalse($this->validator->isSafe($url), "Expected URL to be blocked: {$url}");
        $this->assertNotNull($this->validator->validate($url));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrlsProvider(): array
    {
        return [
            'loopback IPv4' => ['http://127.0.0.1'],
            'loopback IPv4 subnet' => ['http://127.0.1.5:8080/internal'],
            'localhost' => ['http://localhost'],
            'localhost with trailing dot' => ['http://localhost./admin'],
            'localhost subdomain' => ['http://api.localhost/secret'],
            'AWS metadata endpoint' => ['http://169.254.169.254/latest/meta-data/'],
            'RFC1918 10/8' => ['http://10.0.0.1/internal'],
            'RFC1918 172.16/12' => ['http://172.16.0.1/'],
            'RFC1918 192.168/16' => ['http://192.168.1.1/router'],
            'CGNAT 100.64/10' => ['http://100.64.0.1/'],
            'unspecified 0.0.0.0' => ['http://0.0.0.0/'],
            'IPv6 loopback' => ['http://[::1]/'],
            'IPv6 unique local' => ['http://[fc00::1]/'],
            'IPv6 link-local' => ['http://[fe80::1]/'],
            'IPv4-mapped IPv6 loopback' => ['http://[::ffff:127.0.0.1]/'],
            'IPv4-mapped IPv6 metadata' => ['http://[::ffff:169.254.169.254]/latest/meta-data/'],
            'decimal integer loopback IP' => ['http://2130706433/'],
            'hex loopback IP' => ['http://0x7f000001/'],
            'octal loopback IP' => ['http://0177.0.0.1/'],
            'shorthand loopback IP' => ['http://127.1/'],
            'file scheme' => ['file:///etc/passwd'],
            'ftp scheme' => ['ftp://example.com/file.txt'],
            'gopher scheme' => ['gopher://127.0.0.1:6379/_INFO'],
            'javascript scheme' => ['javascript:alert(1)'],
            'domain resolving to RFC1918' => ['https://private.example.test/'],
            'domain resolving to loopback' => ['https://loopback.example.test/'],
            'domain resolving to IPv6 loopback' => ['https://ipv6-loopback.example.test/'],
            'domain resolving to metadata IP' => ['https://metadata.example.test/'],
            'dual-homed domain with private IP' => ['https://dual-homed.example.test/'],
            'unresolvable domain' => ['https://does-not-resolve.invalid/'],
        ];
    }
}
