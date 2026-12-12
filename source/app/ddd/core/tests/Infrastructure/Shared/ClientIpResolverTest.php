<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

/** @SuppressWarnings("PHPMD.Superglobals") */
class ClientIpResolverTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $originalServer;

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
        unset(
            $_SERVER['HTTP_CLOUDFRONT_VIEWER_ADDRESS'],
            $_SERVER['HTTP_CF_CONNECTING_IP'],
            $_SERVER['HTTP_X_FORWARDED_FOR'],
            $_SERVER['REMOTE_ADDR'],
        );
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
    }

    /** @return array<string, array{0: CdnProvider, 1: array<string, string>, 2: string|null, 3?: bool}> */
    public static function provideResolve(): array
    {
        return [
            'amazon: IPv4 のポートを落とす' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '198.51.100.10:46532', 'HTTP_X_FORWARDED_FOR' => '203.0.113.1'],
                '198.51.100.10',
            ],
            'amazon: IPv6 のポートを落とす' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '2001:db8::1:46532'],
                '2001:db8::1',
            ],
            'amazon: 角かっこ付きの IPv6 は角かっことポートを落とす' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '[2001:db8::1]:46532'],
                '2001:db8::1',
            ],
            'amazon: 偽造した CF-Connecting-IP は見ない' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '198.51.100.10:46532', 'HTTP_CF_CONNECTING_IP' => '192.0.2.99'],
                '198.51.100.10',
            ],
            'amazon: ヘッダーが無ければ X-Forwarded-For の最後' => [
                CdnProvider::Amazon,
                ['HTTP_X_FORWARDED_FOR' => '192.0.2.99, 203.0.113.1'],
                '203.0.113.1',
            ],
            'cloudflare: CF-Connecting-IP を使う' => [
                CdnProvider::Cloudflare,
                ['HTTP_CF_CONNECTING_IP' => '198.51.100.20', 'HTTP_X_FORWARDED_FOR' => '203.0.113.1'],
                '198.51.100.20',
            ],
            'cloudflare: 偽造した CloudFront-Viewer-Address は見ない' => [
                CdnProvider::Cloudflare,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '192.0.2.99:1234', 'HTTP_CF_CONNECTING_IP' => '198.51.100.20'],
                '198.51.100.20',
            ],
            'none: 偽造した CDN のヘッダーは見ない' => [
                CdnProvider::None,
                [
                    'HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '192.0.2.99:1234',
                    'HTTP_CF_CONNECTING_IP' => '192.0.2.98',
                    'HTTP_X_FORWARDED_FOR' => '192.0.2.97, 203.0.113.1',
                ],
                '203.0.113.1',
            ],
            'none: X-Forwarded-For が無ければ REMOTE_ADDR' => [
                CdnProvider::None,
                ['REMOTE_ADDR' => '203.0.113.2'],
                '203.0.113.2',
            ],
            'none: どれも無ければ null' => [
                CdnProvider::None,
                [],
                null,
            ],
            'amazon: CloudFront-Viewer-Address が IP の形でなければ null' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => 'not-an-ip:443'],
                null,
            ],
            'cloudflare: CF-Connecting-IP が IP の形でなければ null' => [
                CdnProvider::Cloudflare,
                ['HTTP_CF_CONNECTING_IP' => 'not-an-ip'],
                null,
            ],
            'none: X-Forwarded-For の最後が IP の形でなければ null（列に入りきらない長さ）' => [
                CdnProvider::None,
                ['HTTP_X_FORWARDED_FOR' => '192.0.2.97, ' . str_repeat('x', 200)],
                null,
            ],
            'none: REMOTE_ADDR が IP の形でなければ null' => [
                CdnProvider::None,
                ['REMOTE_ADDR' => 'not-an-ip'],
                null,
            ],
            'none: X-Forwarded-For を信頼しなければ REMOTE_ADDR' => [
                CdnProvider::None,
                ['HTTP_X_FORWARDED_FOR' => '192.0.2.97, 192.0.2.98', 'REMOTE_ADDR' => '203.0.113.2'],
                '203.0.113.2',
                false,
            ],
            'amazon: X-Forwarded-For を信頼しなくても CDN のヘッダーは使う' => [
                CdnProvider::Amazon,
                ['HTTP_CLOUDFRONT_VIEWER_ADDRESS' => '198.51.100.10:46532', 'HTTP_X_FORWARDED_FOR' => '192.0.2.97', 'REMOTE_ADDR' => '203.0.113.2'],
                '198.51.100.10',
                false,
            ],
            'amazon: X-Forwarded-For を信頼せず CDN のヘッダーも無ければ REMOTE_ADDR' => [
                CdnProvider::Amazon,
                ['HTTP_X_FORWARDED_FOR' => '192.0.2.97', 'REMOTE_ADDR' => '203.0.113.2'],
                '203.0.113.2',
                false,
            ],
        ];
    }

    /** @param array<string, string> $server */
    #[DataProvider('provideResolve')]
    public function testResolve(CdnProvider $cdnProvider, array $server, string|null $expected, bool $trustXForwardedFor = true): void
    {
        foreach ($server as $key => $value) {
            $_SERVER[$key] = $value;
        }

        $resolver = new ClientIpResolver($cdnProvider, $trustXForwardedFor);

        $this->assertSame($expected, $resolver->resolve());
    }
}
