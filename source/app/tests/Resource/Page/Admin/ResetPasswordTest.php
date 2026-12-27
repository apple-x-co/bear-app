<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\ResetAdminPasswordUseCase;
use AppCore\Application\Admin\VerifyUrlSignatureUseCase;
use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignature;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use BEAR\Resource\ResourceInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use MyVendor\MyProject\InputQuery\Admin\ResetPasswordInput;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;
use Ray\WebFormModule\FormInterface;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

final class ResetPasswordTest extends TestCase
{
    private InjectorInterface $injector;
    private ResourceInterface $resource;

    #[Override]
    protected function setUp(): void
    {
        $this->injector = Injector::getInstance('html-app');
        $this->resource = $this->injector->getInstance(ResourceInterface::class);
    }

    public function testOnGetWithBrokenSignature(): void
    {
        $ro = $this->resource->get('page://self/admin/reset-password', ['signature' => 'broken']);

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.decrypt_error', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnGetWithExpiredSignature(): void
    {
        $ro = $this->resource->get('page://self/admin/reset-password', ['signature' => $this->expiredSignature()]);

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.expired', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnPostWithBrokenSignature(): void
    {
        $ro = $this->page()->onPost($this->input('broken'));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.decrypt_error', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnPostWithExpiredSignature(): void
    {
        $ro = $this->page()->onPost($this->input($this->expiredSignature()));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.expired', $this->errorMessage($ro->headers['Location']));
    }

    /**
     * インターセプターを通さずに作る。onPost の #[FormValidation]（CSRF トークンの確認）と
     * #[Transactional] を飛ばして、署名のエラーの扱いだけを確かめるため
     */
    private function page(): ResetPassword
    {
        $page = new ResetPassword(
            $this->injector->getInstance(AdminUriBuilderInterface::class),
            $this->injector->getInstance(ErrorNoticeStoreInterface::class),
            $this->injector->getInstance(FormInterface::class, 'admin_password_reset_form'),
            $this->injector->getInstance(VerifyUrlSignatureUseCase::class),
            $this->injector->getInstance(ResetAdminPasswordUseCase::class),
        );
        $page->setAdminContext($this->injector->getInstance(AdminContextInterface::class));

        return $page;
    }

    private function input(string $signature): ResetPasswordInput
    {
        return new ResetPasswordInput('new-password', $signature, 'token', null);
    }

    private function expiredSignature(): string
    {
        $encrypter = $this->injector->getInstance(UrlSignatureEncrypterInterface::class);

        return $encrypter->encrypt(new UrlSignature(new DateTimeImmutable('-1 minute'), 'admin@example.com'));
    }

    /** 設定したベース URL（ADMIN_BASE_URL）を含む、エラー画面の URL */
    private function errorUrl(): string
    {
        return (string) $this->injector->getInstance(AdminUriBuilderInterface::class)->build('/error');
    }

    private function errorMessage(string $location): string|null
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $id = $query['id'] ?? null;
        $this->assertIsString($id);

        return $this->injector->getInstance(ErrorNoticeStoreInterface::class)->find($id)?->message;
    }
}
