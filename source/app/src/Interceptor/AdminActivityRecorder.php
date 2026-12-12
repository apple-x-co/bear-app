<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\AdminActivity\AdminActivityResult;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Http\ClientIpResolverInterface;
use AppCore\Infrastructure\Query\AdminActivityLogCommandInterface;
use BEAR\Resource\ResourceObject;
use MyVendor\MyProject\Annotation\AdminActivityLog;
use Override;
use Ray\Aop\MethodInterceptor;
use Ray\Aop\MethodInvocation;
use Throwable;

use function assert;

/**
 * 管理者の活動ログを記録する
 *
 * 操作者はメソッドの実行前に取る（ログアウト・退会のあとはセッションから消えるため）。
 * 記録は実行後に行い、例外が出たら失敗として記録する。
 * ログイン・ログアウト・パスワード再確認は AdminAuthentication が記録する（失敗が例外ではなくコールバックで返るため）。
 */
final readonly class AdminActivityRecorder implements MethodInterceptor
{
    public function __construct(
        private AdminActivityLogCommandInterface $activityLogCommand,
        private AdminAuthenticatorInterface $authenticator,
        private ClientIpResolverInterface $clientIpResolver,
    ) {
    }

    #[Override]
    public function invoke(MethodInvocation $invocation): mixed
    {
        $activityLog = $invocation->getMethod()->getAnnotation(AdminActivityLog::class);
        assert($activityLog instanceof AdminActivityLog);

        $ro = $invocation->getThis();
        assert($ro instanceof ResourceObject);

        // クエリには POST された値（パスワードなど）が入るので付けない
        $resourceUri = "{$ro->uri->scheme}://{$ro->uri->host}{$ro->uri->path}";
        $adminId = $this->authenticator->getUserId();

        try {
            $result = $invocation->proceed();
        } catch (Throwable $throwable) {
            $this->record($adminId, $activityLog, AdminActivityResult::Failure, $resourceUri);

            throw $throwable;
        }

        $this->record($adminId, $activityLog, AdminActivityResult::Success, $resourceUri);

        return $result;
    }

    private function record(
        int|null $adminId,
        AdminActivityLog $activityLog,
        AdminActivityResult $result,
        string $resourceUri,
    ): void {
        $this->activityLogCommand->add(
            $adminId,
            $activityLog->activity,
            $result,
            $resourceUri,
            $this->clientIpResolver->resolve() ?? '',
        );
    }
}
