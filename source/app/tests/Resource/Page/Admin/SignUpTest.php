<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\CreateAdminUseCase;
use AppCore\Application\Admin\VerifyUrlSignatureUseCase;
use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignature;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use MyVendor\MyProject\InputQuery\Admin\SignUpInput;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;
use Ray\WebFormModule\FormInterface;

final class SignUpTest extends TestCase
{
    private InjectorInterface $injector;

    #[Override]
    protected function setUp(): void
    {
        $this->injector = Injector::getInstance('html-app');
    }

    public function testOnPostWithBrokenSignature(): void
    {
        $ro = $this->page()->onPost($this->input('broken'));

        $this->assertSame(303, $ro->code);
        $this->assertSame($this->errorUrl(), $ro->headers['Location']);
        $this->assertSame('admin.sign_up.decrypt_error', $this->errorMessage());
    }

    public function testOnPostWithExpiredSignature(): void
    {
        $ro = $this->page()->onPost($this->input($this->expiredSignature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame($this->errorUrl(), $ro->headers['Location']);
        $this->assertSame('admin.sign_up.expired', $this->errorMessage());
    }

    /**
     * インターセプターを通さずに作る。onPost の #[FormValidation]（CSRF トークンの確認）と
     * #[Transactional] を飛ばして、署名のエラーの扱いだけを確かめるため
     */
    private function page(): SignUp
    {
        $page = new SignUp(
            $this->injector->getInstance(AdminUriBuilderInterface::class),
            $this->injector->getInstance(CreateAdminUseCase::class),
            $this->injector->getInstance(VerifyUrlSignatureUseCase::class),
            $this->injector->getInstance(FormInterface::class, 'admin_sign_up_form'),
        );
        $page->setAdminContext($this->injector->getInstance(AdminContextInterface::class));

        return $page;
    }

    private function input(string $signature): SignUpInput
    {
        return new SignUpInput('username', 'Display Name', 'password', $signature, 'token', null);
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

    private function errorMessage(): mixed
    {
        return $this->injector->getInstance(AdminContextInterface::class)->getSessionValue('error:message');
    }
}
