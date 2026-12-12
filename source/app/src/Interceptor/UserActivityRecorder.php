<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\Auth\UserAuthenticatorInterface;
use AppCore\Domain\Http\ClientIpResolverInterface;
use AppCore\Domain\UserActivity\UserActivityResult;
use AppCore\Infrastructure\Query\UserActivityLogCommandInterface;
use BEAR\Resource\ResourceObject;
use MyVendor\MyProject\Annotation\UserActivityLog;
use Override;
use Ray\Aop\MethodInterceptor;
use Ray\Aop\MethodInvocation;
use Throwable;

use function assert;

/**
 * ユーザーの活動ログを記録する
 *
 * 操作者はメソッドの実行前に取る（退会などのあとはセッションから消えるため）。
 * 記録は実行後に行い、例外が出たら失敗として記録する。
 * ログイン・ログアウトは UserAuthentication が記録する（失敗が例外ではなくコールバックで返るため）。
 */
final readonly class UserActivityRecorder implements MethodInterceptor
{
    public function __construct(
        private UserActivityLogCommandInterface $activityLogCommand,
        private UserAuthenticatorInterface $authenticator,
        private ClientIpResolverInterface $clientIpResolver,
    ) {
    }

    #[Override]
    public function invoke(MethodInvocation $invocation): mixed
    {
        $activityLog = $invocation->getMethod()->getAnnotation(UserActivityLog::class);
        assert($activityLog instanceof UserActivityLog);

        $ro = $invocation->getThis();
        assert($ro instanceof ResourceObject);

        // クエリには POST された値（パスワードなど）が入るので付けない
        $resourceUri = "{$ro->uri->scheme}://{$ro->uri->host}{$ro->uri->path}";
        $userId = $this->authenticator->isValid() ? $this->authenticator->getIdentity()->id : null;

        try {
            $result = $invocation->proceed();
        } catch (Throwable $throwable) {
            $this->record($userId, $activityLog, UserActivityResult::Failure, $resourceUri);

            throw $throwable;
        }

        $this->record($userId, $activityLog, UserActivityResult::Success, $resourceUri);

        return $result;
    }

    private function record(
        int|null $userId,
        UserActivityLog $activityLog,
        UserActivityResult $result,
        string $resourceUri,
    ): void {
        $this->activityLogCommand->add(
            $userId,
            $activityLog->activity,
            $result,
            $resourceUri,
            $this->clientIpResolver->resolve() ?? '',
        );
    }
}
