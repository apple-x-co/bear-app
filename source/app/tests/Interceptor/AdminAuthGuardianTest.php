<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use BEAR\Resource\ResourceInterface;
use MyVendor\MyProject\Injector;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ray\Di\AbstractModule;

final class AdminAuthGuardianTest extends TestCase
{
    /**
     * 入力エラーの画面を出す前に、ログイン画面へ移す
     *
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputProvider')]
    public function testInvalidSessionIsRedirectedBeforeValidation(string $uri, array $input): void
    {
        $authenticator = $this->createStub(AdminAuthenticatorInterface::class);
        $authenticator->method('isValid')->willReturn(false);
        $authenticator->method('getUnauthRedirect')->willReturn('/admin/login');

        $module = new class ($authenticator) extends AbstractModule {
            public function __construct(private readonly AdminAuthenticatorInterface $authenticator)
            {
                parent::__construct();
            }

            #[Override]
            protected function configure(): void
            {
                $this->bind(AdminAuthenticatorInterface::class)->toInstance($this->authenticator);
            }
        };

        $ro = Injector::getOverrideInstance('html-app', $module)
            ->getInstance(ResourceInterface::class)
            ->post($uri, $input + ['__csrf_token' => '']);

        $this->assertSame(302, $ro->code);
        $this->assertSame('/admin/login?unauthenticated', $ro->headers['Location']);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function invalidInputProvider(): iterable
    {
        yield 'Password' => ['page://self/admin/settings/password', ['oldPassword' => '', 'password' => '', 'passwordConfirmation' => '']];
        yield 'PasswordConfirm' => ['page://self/admin/password-confirm', ['password' => '']];
    }
}
