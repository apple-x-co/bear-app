<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\AccessControl\AccessControl;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\ForbiddenException;
use AppCore\Domain\LoggerInterface;
use MyVendor\MyProject\Annotation\RequiredPermission;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Aop\ReflectiveMethodInvocation;

final class AdminAuthorizationTest extends TestCase
{
    /** @var list<string> */
    private array $logs = [];

    public function testDeniedOperationIsLogged(): void
    {
        $accessControl = (new AccessControl())->addResource('settings');

        try {
            $this->invoke($accessControl);
            $this->fail('ForbiddenException was not thrown');
        } catch (ForbiddenException) {
            $this->assertSame(
                ['forbidden admin_id:1 resource:settings permission:Write method:' . self::class . '::protectedOperation'],
                $this->logs,
            );
        }
    }

    public function testAllowedOperationIsNotLogged(): void
    {
        $accessControl = (new AccessControl())->addResource('settings')->allow('settings', Permission::Write);

        $this->assertSame('done', $this->invoke($accessControl));
        $this->assertSame([], $this->logs);
    }

    #[RequiredPermission('settings', Permission::Write)]
    public function protectedOperation(): string
    {
        return 'done';
    }

    /** @psalm-suppress InvalidArgument Ray.Aop の型エイリアスを Psalm が解決できないため */
    private function invoke(AccessControl $accessControl): mixed
    {
        $authenticator = $this->createStub(AdminAuthenticatorInterface::class);
        $authenticator->method('getUserId')->willReturn(1);
        $authenticator->method('getAccessControl')->willReturn($accessControl);

        $logger = new class ($this->logs) implements LoggerInterface {
            /** @param list<string> $logs */
            public function __construct(private array &$logs)
            {
            }

            #[Override]
            public function log(string $message): void
            {
                $this->logs[] = $message;
            }
        };

        $interceptor = new AdminAuthorization($authenticator, $logger);

        return (new ReflectiveMethodInvocation($this, 'protectedOperation', [], [$interceptor]))->proceed();
    }
}
