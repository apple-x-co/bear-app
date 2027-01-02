<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin\Settings;

use AppCore\Application\Admin\UpdateAdminPasswordUseCase;
use AppCore\Domain\Admin\Admin;
use AppCore\Domain\Admin\AdminPasswordUpdaterInterface;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\LoggerInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use MyVendor\MyProject\InputQuery\Admin\UpdatePasswordInput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ray\WebFormModule\FormInterface;
use RuntimeException;

final class PasswordTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];

    /** 先にログインし直すと、更新で本人のセッションも無効になるため、順番も確かめる */
    public function testOnPostLogsInAgainAfterPasswordIsUpdated(): void
    {
        $authenticator = $this->authenticator();
        $authenticator->expects($this->once())
            ->method('login')
            ->with('admin1', 'new-password')
            ->willReturnCallback(function (): void {
                $this->calls[] = 'login';
            });

        $ro = $this->page($authenticator)->onPost($this->input());

        $this->assertSame(303, $ro->code);
        $this->assertSame(['update', 'login'], $this->calls);
    }

    public function testOnPostWithWrongOldPassword(): void
    {
        $authenticator = $this->authenticator();
        $authenticator->method('verifyPassword')->willThrowException(new RuntimeException());
        $authenticator->expects($this->never())->method('login');

        $ro = $this->page($authenticator)->onPost($this->input());

        $this->assertTrue($ro->body['authError']);
        $this->assertSame([], $this->calls);
    }

    private function authenticator(): AdminAuthenticatorInterface&MockObject
    {
        $authenticator = $this->createMock(AdminAuthenticatorInterface::class);
        $authenticator->method('getUserName')->willReturn('admin1');
        $authenticator->method('getUserId')->willReturn(1);

        return $authenticator;
    }

    /** インターセプターを通さずに作る。ログインやパスワードの再確認を飛ばし、更新とログインし直しだけを確かめるため */
    private function page(AdminAuthenticatorInterface $authenticator): Password
    {
        $updater = $this->createStub(AdminPasswordUpdaterInterface::class);
        $updater->method('update')->willReturnCallback(function (): void {
            $this->calls[] = 'update';
        });

        $now = new DateTimeImmutable();
        $adminRepository = $this->createStub(AdminRepositoryInterface::class);
        $adminRepository->method('findById')->willReturn(new Admin(1, 'admin1', 'hash', 'Admin1', true, [], $now, $now));

        $injector = Injector::getInstance('html-app');
        $page = new Password(
            $authenticator,
            $injector->getInstance(AdminUriBuilderInterface::class),
            $this->createStub(FormInterface::class),
            $injector->getInstance(LanguageInterface::class),
            new UpdateAdminPasswordUseCase(
                new Address('from@example.com'),
                $updater,
                $adminRepository,
                $this->createStub(PasswordHasherInterface::class),
                $this->createStub(LoggerInterface::class),
                $this->createStub(TransportInterface::class),
            ),
        );
        $page->setAdminContext($this->createStub(AdminContextInterface::class));

        return $page;
    }

    private function input(): UpdatePasswordInput
    {
        return new UpdatePasswordInput('old-password', 'new-password', 'new-password', '', null);
    }
}
