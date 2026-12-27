<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\VerifyAdminEmailUseCase;
use AppCore\Domain\Admin\EmailUrlSignature;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

final class EmailVerifyTest extends TestCase
{
    private const int ADMIN_ID = 1;

    private InjectorInterface $injector;

    #[Override]
    protected function setUp(): void
    {
        $this->injector = Injector::getInstance('html-app');
    }

    public function testOnGetWithBrokenSignature(): void
    {
        $ro = $this->page()->onGet('broken');

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.email_verify.decrypt_error', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnGetWithExpiredSignature(): void
    {
        $ro = $this->page()->onGet($this->signature(self::ADMIN_ID, '-1 minute'));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.email_verify.expired', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnGetWithAnotherAdminsSignature(): void
    {
        $ro = $this->page()->onGet($this->signature(self::ADMIN_ID + 1, '+1 hour'));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.email_verify.wrong_email', $this->errorMessage($ro->headers['Location']));
    }

    /**
     * インターセプターを通さずに作る。#[AdminGuard]（ログインの確認）と #[Transactional] を飛ばし、
     * ログイン中の管理者は ADMIN_ID として、署名のエラーの扱いだけを確かめるため
     */
    private function page(): EmailVerify
    {
        $authenticator = $this->createStub(AdminAuthenticatorInterface::class);
        $authenticator->method('getUserId')->willReturn(self::ADMIN_ID);

        $page = new EmailVerify(
            $authenticator,
            $this->injector->getInstance(AdminUriBuilderInterface::class),
            $this->injector->getInstance(ErrorNoticeStoreInterface::class),
            $this->injector->getInstance(LanguageInterface::class),
            $this->injector->getInstance(VerifyAdminEmailUseCase::class),
        );
        $page->setAdminContext($this->injector->getInstance(AdminContextInterface::class));

        return $page;
    }

    private function signature(int $adminId, string $expires): string
    {
        $encrypter = $this->injector->getInstance(UrlSignatureEncrypterInterface::class);

        return $encrypter->encrypt(new EmailUrlSignature($adminId, new DateTimeImmutable($expires), 'admin@example.com'));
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
