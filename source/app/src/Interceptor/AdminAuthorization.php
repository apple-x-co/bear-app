<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\ForbiddenException;
use AppCore\Domain\LoggerInterface;
use MyVendor\MyProject\Annotation\RequiredPermission;
use Override;
use Ray\Aop\MethodInterceptor;
use Ray\Aop\MethodInvocation;
use Ray\Aop\WeavedInterface;
use Ray\Di\Di\Named;

use function get_parent_class;
use function sprintf;

final readonly class AdminAuthorization implements MethodInterceptor
{
    public function __construct(
        private AdminAuthenticatorInterface $authenticator,
        #[Named('admin')]
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function invoke(MethodInvocation $invocation): mixed
    {
        $requiredPermission = $invocation->getMethod()->getAnnotation(RequiredPermission::class);
        if ($requiredPermission === null) {
            throw new ForbiddenException();
        }

        $ac = $this->authenticator->getAccessControl();
        if (! $ac->isAllowed($requiredPermission->resourceName, $requiredPermission->permission)) {
            $this->logDenied($invocation, $requiredPermission);

            throw new ForbiddenException($requiredPermission->resourceName . ',' . $requiredPermission->permission->name);
        }

        return $invocation->proceed();
    }

    /**
     * 権限のない操作を、だれが何をしようとしたかを追えるように記録する
     *
     * リクエストの値は、個人情報やパスワードを含むことがあるので記録しない
     *
     * @param MethodInvocation<T> $invocation
     *
     * @template T of object
     */
    private function logDenied(MethodInvocation $invocation, RequiredPermission $requiredPermission): void
    {
        $object = $invocation->getThis();
        // AOP が作った子クラスの名前（末尾に数字が付く）ではなく、元のクラスの名前を記録する
        $className = $object instanceof WeavedInterface ? get_parent_class($object) : $object::class;

        $this->logger->log(sprintf(
            'forbidden admin_id:%s resource:%s permission:%s method:%s::%s',
            (string) $this->authenticator->getUserId(),
            $requiredPermission->resourceName,
            $requiredPermission->permission->name,
            (string) $className,
            $invocation->getMethod()->name,
        ));
    }
}
