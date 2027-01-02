<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin\Settings;

use AppCore\Domain\Admin\Admin;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\AbstractModule;

/** アトリビュートの順番を確かめるため、インターセプターを通して呼ぶ */
final class EmailsTest extends TestCase
{
    /** パスワードの変更で無効になったセッションには管理者の ID が残っているので、入力エラーでも読み込ませない */
    public function testInvalidSessionCannotLoadAdminByValidationError(): void
    {
        $adminRepository = $this->createMock(AdminRepositoryInterface::class);
        $adminRepository->expects($this->never())->method('findById');

        $ro = $this->postInvalidInput(false, $adminRepository);

        $this->assertSame(302, $ro->code);
        $this->assertSame('/admin/login?unauthenticated', $ro->headers['Location']);
    }

    public function testValidationErrorShowsAdmin(): void
    {
        $now = new DateTimeImmutable();
        $admin = new Admin(1, 'admin1', 'hash', 'Admin1', true, [], $now, $now);
        $adminRepository = $this->createStub(AdminRepositoryInterface::class);
        $adminRepository->method('findById')->willReturn($admin);

        $ro = $this->postInvalidInput(true, $adminRepository);

        $this->assertSame(200, $ro->code);
        $this->assertSame($admin, $ro->body['admin']);
    }

    private function postInvalidInput(bool $isValidSession, AdminRepositoryInterface $adminRepository): ResourceObject
    {
        $authenticator = $this->createStub(AdminAuthenticatorInterface::class);
        $authenticator->method('isValid')->willReturn($isValidSession);
        $authenticator->method('getUserId')->willReturn(1);
        $authenticator->method('getUnauthRedirect')->willReturn('/admin/login');

        $module = new class ($authenticator, $adminRepository) extends AbstractModule {
            public function __construct(
                private readonly AdminAuthenticatorInterface $authenticator,
                private readonly AdminRepositoryInterface $adminRepository,
            ) {
                parent::__construct();
            }

            #[Override]
            protected function configure(): void
            {
                $this->bind(AdminAuthenticatorInterface::class)->toInstance($this->authenticator);
                $this->bind(AdminRepositoryInterface::class)->toInstance($this->adminRepository);
            }
        };

        return Injector::getOverrideInstance('html-app', $module)
            ->getInstance(ResourceInterface::class)
            ->post('page://self/admin/settings/emails', ['emailAddress' => '', '__csrf_token' => '']);
    }
}
