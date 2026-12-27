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
        $id = $store->add(new ErrorNotice('admin.sign_up.email_already_exists', 'Join', 'https://example.com/join'));
        $store->add(new ErrorNotice('admin.reset_password.decrypt_error', 'Forgot password', 'https://example.com/forgot-password'));

        // 別の案内が後から保存されても入れ替わらず、再読み込みしても同じ案内を表示する
        for ($i = 0; $i < 2; $i++) {
            $ro = $this->resource->get('page://self/admin/error', ['id' => $id]);
            $html = (string) $ro;

            $this->assertSame(200, $ro->code);
            $this->assertStringContainsString('このEメールアドレスはすでに登録されています', $html);
            $this->assertSame('https://example.com/join', $ro->body['returnUrl']);
            $this->assertStringContainsString('return "Join"', $html);
        }
    }

    public function testOnGetWithoutId(): void
    {
        $this->assertUnavailable([]);
    }

    public function testOnGetWithUnknownId(): void
    {
        $this->assertUnavailable(['id' => 'unknown']);
    }

    /** @param array<string, string> $query */
    private function assertUnavailable(array $query): void
    {
        $ro = $this->resource->get('page://self/admin/error', $query);

        $this->assertSame(200, $ro->code);
        $this->assertStringContainsString('エラーの内容を表示できませんでした。もう一度操作してください', (string) $ro);
        $this->assertSame(
            (string) $this->injector->getInstance(AdminUriBuilderInterface::class)->build('/index'),
            $ro->body['returnUrl'],
        );
    }
}
