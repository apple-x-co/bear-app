<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\AdminActivity\AdminActivity;
use AppCore\Domain\AdminActivity\AdminActivityResult;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AdminPasswordLocking;
use AppCore\Domain\Auth\MaxAttemptsExceeded;
use AppCore\Domain\Auth\MultipleMatches;
use AppCore\Domain\Auth\ParameterMissingException;
use AppCore\Domain\Auth\PasswordIncorrect;
use AppCore\Domain\Auth\PasswordMissing;
use AppCore\Domain\Auth\UsernameMissing;
use AppCore\Domain\Auth\UsernameNotFound;
use AppCore\Domain\Http\ClientIpResolverInterface;
use AppCore\Domain\Session\SessionInterface;
use AppCore\Domain\Throttle\ThrottlingHandlerInterface;
use AppCore\Infrastructure\Query\AdminActivityLogCommandInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use Aura\Auth\Exception\MultipleMatches as AuraMultipleMatches;
use Aura\Auth\Exception\PasswordIncorrect as AuraPasswordIncorrect;
use Aura\Auth\Exception\PasswordMissing as AuraPasswordMissing;
use Aura\Auth\Exception\UsernameMissing as AuraUsernameMissing;
use Aura\Auth\Exception\UsernameNotFound as AuraUsernameNotFound;
use BEAR\Resource\NullRenderer;
use BEAR\Resource\ResourceObject;
use DateTimeImmutable;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminLogin;
use MyVendor\MyProject\Annotation\AdminLogout;
use MyVendor\MyProject\Annotation\AdminVerifyPassword;
use MyVendor\MyProject\InputQuery\Admin\LoginUserInput;
use MyVendor\MyProject\InputQuery\Admin\UserPasswordInput;
use Override;
use Ray\Aop\MethodInterceptor;
use Ray\Aop\MethodInvocation;
use Ray\Di\Di\Named;
use Throwable;

use function array_filter;
use function array_shift;
use function assert;
use function call_user_func;
use function hash;
use function is_string;

/**
 * Admin認証
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class AdminAuthentication implements MethodInterceptor
{
    public function __construct(
        private AdminActivityLogCommandInterface $activityLogCommand,
        private AdminQueryInterface $adminQuery,
        #[Named('admin_auth_attempt_interval')]
        private string $attemptInterval,
        private AdminAuthenticatorInterface $authenticator,
        private ClientIpResolverInterface $clientIpResolver,
        #[Named('admin_auth_max_attempts')]
        private int $maxAttempts,
        private SessionInterface $session,
        private ThrottlingHandlerInterface $throttlingHandler,
    ) {
    }

    /** @psalm-suppress ArgumentTypeCoercion */
    #[Override]
    public function invoke(MethodInvocation $invocation): mixed
    {
        $method = $invocation->getMethod();

        $login = $method->getAnnotation(AdminLogin::class);
        if ($login instanceof AdminLogin) {
            // @phpstan-ignore-next-line
            return $this->login($invocation, $login->onFailure);
        }

        $logout = $method->getAnnotation(AdminLogout::class);
        if ($logout instanceof AdminLogout) {
            // @phpstan-ignore-next-line
            return $this->logout($invocation);
        }

        $verifyPassword = $method->getAnnotation(AdminVerifyPassword::class);
        if ($verifyPassword instanceof AdminVerifyPassword) {
            // @phpstan-ignore-next-line
            return $this->verifyPassword($invocation, $verifyPassword->onFailure);
        }

        return $invocation->proceed();
    }

    /**
     * @param MethodInvocation<ResourceObject> $invocation
     *
     * @psalm-suppress ArgumentTypeCoercion
     * @SuppressWarnings("PHPMD.ElseExpression")
     */
    private function login(MethodInvocation $invocation, string $onFailure): mixed
    {
        $args = $invocation->getNamedArguments();
        $array = array_filter(
            $args->getArrayCopy(),
            static fn ($arg) => $arg instanceof LoginUserInput,
        );
        if (empty($array)) {
            return call_user_func(
                [$invocation->getThis(), $onFailure],
                new ParameterMissingException(),
            );
        }

        $input = array_shift($array);

        if ($input->isValid()) {
            $throttleKey = hash('sha3-256', $input->username);
            $clientIp = $this->clientIpResolver->resolve() ?? '';

            // ログインを試す前に数え、成功したら clear() で戻す（先に判定すると、同時に来た試行がすべて判定をすり抜ける）
            if ($this->throttlingHandler->countUp($throttleKey, $clientIp, $this->attemptInterval, $this->maxAttempts)) {
                $this->record($invocation, $this->findAdminId($input->username), AdminActivity::Login, AdminActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new MaxAttemptsExceeded(),
                );
            }

            try {
                if ($input->remember === 'yes') {
                    $this->authenticator->rememberLogin($input->username, $input->password);
                } else {
                    $this->authenticator->login($input->username, $input->password);
                }
            } catch (Throwable $throwable) {
                $class = match ($throwable::class) {
                    AuraUsernameMissing::class => UsernameMissing::class,
                    AuraPasswordMissing::class => PasswordMissing::class,
                    AuraUsernameNotFound::class => UsernameNotFound::class,
                    AuraMultipleMatches::class => MultipleMatches::class,
                    AuraPasswordIncorrect::class => PasswordIncorrect::class,
                    default => null,
                };

                if ($class === null) {
                    throw $throwable;
                }

                $this->record($invocation, $this->findAdminId($input->username), AdminActivity::Login, AdminActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new $class(
                        $throwable->getMessage(),
                        $throwable->getCode(),
                        $throwable->getPrevious(),
                    ),
                );
            }

            $this->record($invocation, $this->authenticator->getUserId(), AdminActivity::Login, AdminActivityResult::Success);

            $this->throttlingHandler->clear($throttleKey);

            $continue = $this->session->get('admin_continue', '');
            $expire = (new DateTimeImmutable())->modify('+5 min')->getTimestamp();
            $this->session->set('admin_continue', '');
            $this->session->set('admin_protect.continue', '');
            $this->session->set('admin_protect.locking', AdminPasswordLocking::Unlocked->name);
            $this->session->set('admin_protect.expire', (string) $expire);

            $ro = $invocation->proceed();
            assert($ro instanceof ResourceObject);

            $ro->setRenderer(new NullRenderer());
            $ro->code = StatusCode::FOUND;
            $ro->headers = [
                'Location' => $continue === '' ?
                    $this->authenticator->getAuthRedirect() . '?logged' :
                    $continue,
            ];
            $ro->view = '';
            $ro->body = [];

            return $ro;
        }

        $ro = $invocation->getThis();

        $ro->setRenderer(new NullRenderer());
        $ro->code = StatusCode::FOUND;
        $ro->headers = ['Location' => $this->authenticator->getUnauthRedirect() . '?parameter_error'];
        $ro->view = '';
        $ro->body = [];

        return $ro;
    }

    /**
     * @param MethodInvocation<ResourceObject> $invocation
     *
     * @psalm-suppress ArgumentTypeCoercion
     */
    private function logout(MethodInvocation $invocation): mixed
    {
        $this->session->set('admin_continue', '');
        $this->session->set('admin_protect.continue', '');
        $this->session->set('admin_protect.locking', AdminPasswordLocking::Locked->name);
        $this->session->set('admin_protect.expire', '0');

        // ログアウトするとセッションから消えるので、先に取っておく
        $adminId = $this->authenticator->getUserId();

        $ro = $invocation->proceed();
        assert($ro instanceof ResourceObject);

        $this->authenticator->logout();

        $this->record($invocation, $adminId, AdminActivity::Logout, AdminActivityResult::Success);

        $ro->setRenderer(new NullRenderer());
        $ro->code = StatusCode::FOUND;
        $ro->headers = ['Location' => $this->authenticator->getUnauthRedirect() . '?logged_out'];
        $ro->view = '';
        $ro->body = [];

        return $ro;
    }

    /**
     * @param MethodInvocation<ResourceObject> $invocation
     *
     * @psalm-suppress ArgumentTypeCoercion
     */
    private function verifyPassword(MethodInvocation $invocation, string $onFailure): mixed
    {
        $args = $invocation->getNamedArguments();

        $input = null;
        foreach ($args as $value) {
            if ($value instanceof UserPasswordInput) {
                $input = $value;

                break;
            }
        }

        if ($input === null) {
            return call_user_func(
                [$invocation->getThis(), $onFailure],
                new ParameterMissingException(),
            );
        }

        $userName = $this->authenticator->getUserName();

        if (is_string($userName)) {
            try {
                $this->authenticator->verifyPassword(
                    $userName,
                    $input->password,
                );
            } catch (AuraPasswordIncorrect $passwordIncorrect) {
                $this->record($invocation, $this->authenticator->getUserId(), AdminActivity::PasswordConfirm, AdminActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new PasswordIncorrect(
                        $passwordIncorrect->getMessage(),
                        $passwordIncorrect->getCode(),
                        $passwordIncorrect->getPrevious(),
                    ),
                );
            }

            $continue = $this->session->get('admin_protect.continue', '');
            $expire = (new DateTimeImmutable())->modify('+5 min')->getTimestamp();
            $this->session->set('admin_protect.continue', '');
            $this->session->set('admin_protect.locking', AdminPasswordLocking::Unlocked->name);
            $this->session->set('admin_protect.expire', (string) $expire);

            $this->record($invocation, $this->authenticator->getUserId(), AdminActivity::PasswordConfirm, AdminActivityResult::Success);

            $ro = $invocation->proceed();
            assert($ro instanceof ResourceObject);

            $ro->setRenderer(new NullRenderer());
            $ro->code = StatusCode::FOUND;
            $ro->headers = [
                'Location' => $continue === '' ?
                    $this->authenticator->getAuthRedirect() :
                    $continue,
            ];
            $ro->view = '';
            $ro->body = [];

            return $ro;
        }

        return call_user_func(
            [$invocation->getThis(), $onFailure],
            new PasswordIncorrect(),
        );
    }

    /**
     * 入力されたユーザー名が実在する管理者のものなら、その ID を返す
     *
     * ユーザー名の欄にパスワードを入れてしまうこともあるので、入力値そのものは記録しない
     */
    private function findAdminId(string $username): int|null
    {
        $row = $this->adminQuery->idByUsername($username);

        return $row === null ? null : (int) $row['id'];
    }

    /** @param MethodInvocation<ResourceObject> $invocation */
    private function record(
        MethodInvocation $invocation,
        int|null $adminId,
        AdminActivity $activity,
        AdminActivityResult $result,
    ): void {
        // クエリには POST された値（パスワードなど）が入るので付けない
        $uri = $invocation->getThis()->uri;

        $this->activityLogCommand->add(
            $adminId,
            $activity,
            $result,
            "{$uri->scheme}://{$uri->host}{$uri->path}",
            $this->clientIpResolver->resolve() ?? '',
        );
    }
}
