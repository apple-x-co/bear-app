<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\AccessControl\AccessControl;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\ForbiddenException;
use AppCore\Domain\LoggerInterface;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Aop\Bind;
use Ray\Aop\NullInterceptor;
use Ray\Aop\ReflectiveMethodInvocation;
use Ray\Aop\WeavedInterface;
use Ray\Aop\Weaver;

use function sys_get_temp_dir;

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
                ['forbidden admin_id:1 resource:settings permission:Write method:' . FakeProtectedOperation::class . '::protectedOperation'],
                $this->logs,
            );
        }
    }

    /** @psalm-suppress InvalidArgument Ray.Aop の型エイリアスを Psalm が解決できないため */
    public function testOriginalClassNameIsLoggedForWovenObject(): void
    {
        $bind = (new Bind())->bindInterceptors('protectedOperation', [new NullInterceptor()]);
        $woven = (new Weaver($bind, sys_get_temp_dir()))->newInstance(FakeProtectedOperation::class, []);
        $this->assertInstanceOf(WeavedInterface::class, $woven);
        $this->assertInstanceOf(FakeProtectedOperation::class, $woven);

        try {
            $this->invoke((new AccessControl())->addResource('settings'), $woven);
            $this->fail('ForbiddenException was not thrown');
        } catch (ForbiddenException) {
            $this->assertSame(
                ['forbidden admin_id:1 resource:settings permission:Write method:' . FakeProtectedOperation::class . '::protectedOperation'],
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

    /** @psalm-suppress InvalidArgument Ray.Aop の型エイリアスを Psalm が解決できないため */
    private function invoke(AccessControl $accessControl, FakeProtectedOperation $target = new FakeProtectedOperation()): mixed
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

        return (new ReflectiveMethodInvocation($target, 'protectedOperation', [], [$interceptor]))->proceed();
    }
}
