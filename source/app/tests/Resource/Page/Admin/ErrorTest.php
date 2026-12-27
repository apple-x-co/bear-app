<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use BEAR\Resource\ResourceInterface;
use MyVendor\MyProject\Injector;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;

use function html_entity_decode;
use function preg_match;

final class ErrorTest extends TestCase
{
    private InjectorInterface $injector;
    private ResourceInterface $resource;

    #[Override]
    protected function setUp(): void
    {
        $this->injector = Injector::getInstance('html-app');
        $this->resource = $this->injector->getInstance(ResourceInterface::class);
    }

    public function testOnGet(): void
    {
        $store = $this->injector->getInstance(ErrorNoticeStoreInterface::class);
        $joinId = $store->add(new ErrorNotice('admin.sign_up.email_already_exists', 'Join', 'https://example.com/join'));
        $forgotId = $store->add(new ErrorNotice('admin.reset_password.decrypt_error', 'Forgot password', 'https://example.com/forgot-password'));

        // ID ごとの案内を表示する。別の案内を開いた後に再読み込みしても変わらない
        $this->assertNotice($joinId, 'このEメールアドレスはすでに登録されています', 'Join', 'https://example.com/join');
        $this->assertNotice($forgotId, 'パスワードリセット時にエラーが発生しました', 'Forgot password', 'https://example.com/forgot-password');
        $this->assertNotice($joinId, 'このEメールアドレスはすでに登録されています', 'Join', 'https://example.com/join');
    }

    public function testOnGetWithoutId(): void
    {
        $this->assertUnavailable([]);
    }

    public function testOnGetWithUnknownId(): void
    {
        $this->assertUnavailable(['id' => 'unknown']);
    }

    private function assertNotice(string $id, string $message, string $returnName, string $returnUrl): void
    {
        $ro = $this->resource->get('page://self/admin/error', ['id' => $id]);

        $this->assertSame(200, $ro->code);
        $this->assertNoticeHtml((string) $ro, $message, $returnName, $returnUrl);
    }

    /** 属性の URL は `&#x2F;` のようにエスケープされるので、デコードしてから確かめる */
    private function assertNoticeHtml(string $html, string $message, string $returnName, string $returnUrl): void
    {
        $this->assertStringContainsString($message, $html);
        $this->assertSame(1, preg_match('/<a href="([^"]*)"[^>]*>([^<]*)<\/a>/', $html, $matches));
        $this->assertSame($returnUrl, html_entity_decode($matches[1]));
        $this->assertSame('return "' . $returnName . '"', html_entity_decode($matches[2]));
    }

    /** @param array<string, string> $query */
    private function assertUnavailable(array $query): void
    {
        $ro = $this->resource->get('page://self/admin/error', $query);

        $this->assertSame(200, $ro->code);
        $this->assertNoticeHtml(
            (string) $ro,
            'エラーの内容を表示できませんでした。もう一度操作してください',
            'Index',
            (string) $this->injector->getInstance(AdminUriBuilderInterface::class)->build('/index'),
        );
    }
}
