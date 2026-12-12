<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\Auth\MultipleMatches;
use AppCore\Domain\Auth\ParameterMissingException;
use AppCore\Domain\Auth\PasswordIncorrect;
use AppCore\Domain\Auth\PasswordMissing;
use AppCore\Domain\Auth\UserAuthenticatorInterface;
use AppCore\Domain\Auth\UsernameMissing;
use AppCore\Domain\Auth\UsernameNotFound;
use AppCore\Domain\Http\ClientIpResolverInterface;
use AppCore\Domain\Session\SessionInterface;
use AppCore\Domain\User\UserRepositoryInterface;
use AppCore\Domain\UserActivity\UserActivity;
use AppCore\Domain\UserActivity\UserActivityResult;
use AppCore\Infrastructure\Query\UserActivityLogCommandInterface;
use AppCore\Infrastructure\Query\UserQueryInterface;
use Aura\Auth\Exception\MultipleMatches as AuraMultipleMatches;
use Aura\Auth\Exception\PasswordIncorrect as AuraPasswordIncorrect;
use Aura\Auth\Exception\PasswordMissing as AuraPasswordMissing;
use Aura\Auth\Exception\UsernameMissing as AuraUsernameMissing;
use Aura\Auth\Exception\UsernameNotFound as AuraUsernameNotFound;
use BEAR\Resource\NullRenderer;
use BEAR\Resource\ResourceObject;
use DateTimeImmutable;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\UserLogin;
use MyVendor\MyProject\Annotation\UserLogout;
use MyVendor\MyProject\InputQuery\Customer\LoginUserInput;
use Override;
use Ray\Aop\MethodInterceptor;
use Ray\Aop\MethodInvocation;

use function array_filter;
use function array_shift;
use function assert;
use function call_user_func;

/**
 * User認証
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class UserAuthentication implements MethodInterceptor
{
    public function __construct(
        private UserActivityLogCommandInterface $activityLogCommand,
        private UserAuthenticatorInterface $authenticator,
        private ClientIpResolverInterface $clientIpResolver,
        private SessionInterface $session,
        private UserQueryInterface $userQuery,
        private UserRepositoryInterface $userRepository,
    ) {
    }

    /** @psalm-suppress ArgumentTypeCoercion */
    #[Override]
    public function invoke(MethodInvocation $invocation): mixed
    {
        $login = $invocation->getMethod()->getAnnotation(UserLogin::class);
        if ($login instanceof UserLogin) {
            // @phpstan-ignore-next-line
            return $this->login($invocation, $login->onFailure);
        }

        $logout = $invocation->getMethod()->getAnnotation(UserLogout::class);
        if ($logout instanceof UserLogout) {
            // @phpstan-ignore-next-line
            return $this->logout($invocation);
        }

        return $invocation->proceed();
    }

    /** @param MethodInvocation<ResourceObject> $invocation */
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
            try {
                $this->authenticate($input);
            } catch (AuraUsernameMissing $usernameMissing) {
                $this->record($invocation, $this->findUserId($input->username), UserActivity::Login, UserActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new UsernameMissing(
                        $usernameMissing->getMessage(),
                        $usernameMissing->getCode(),
                        $usernameMissing->getPrevious(),
                    ),
                );
            } catch (AuraPasswordMissing $passwordMissing) {
                $this->record($invocation, $this->findUserId($input->username), UserActivity::Login, UserActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new PasswordMissing(
                        $passwordMissing->getMessage(),
                        $passwordMissing->getCode(),
                        $passwordMissing->getPrevious(),
                    ),
                );
            } catch (AuraUsernameNotFound $usernameNotFound) {
                $this->record($invocation, $this->findUserId($input->username), UserActivity::Login, UserActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new UsernameNotFound(
                        $usernameNotFound->getMessage(),
                        $usernameNotFound->getCode(),
                        $usernameNotFound->getPrevious(),
                    ),
                );
            } catch (AuraMultipleMatches $multipleMatches) {
                $this->record($invocation, $this->findUserId($input->username), UserActivity::Login, UserActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new MultipleMatches(
                        $multipleMatches->getMessage(),
                        $multipleMatches->getCode(),
                        $multipleMatches->getPrevious(),
                    ),
                );
            } catch (AuraPasswordIncorrect $passwordIncorrect) {
                $this->record($invocation, $this->findUserId($input->username), UserActivity::Login, UserActivityResult::Failure);

                return call_user_func(
                    [$invocation->getThis(), $onFailure],
                    new PasswordIncorrect(
                        $passwordIncorrect->getMessage(),
                        $passwordIncorrect->getCode(),
                        $passwordIncorrect->getPrevious(),
                    ),
                );
            }

            $this->record($invocation, $this->authenticator->getIdentity()->id, UserActivity::Login, UserActivityResult::Success);

            $user = $this->userRepository->findByUsername($input->username);
            $user = $user->withLoggedIn(new DateTimeImmutable());
            $this->userRepository->update($user);

            $continue = $this->session->get('user_continue', '');
            $this->session->set('user_continue', '');

            $ro = $invocation->proceed();
            assert($ro instanceof ResourceObject);

            $ro->setRenderer(new NullRenderer());
            $ro->code = StatusCode::FOUND;
            $ro->headers = [
                'Location' => $continue === '' ? $this->authenticator->getAuthRedirect() . '?logged' : $continue,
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

    private function authenticate(LoginUserInput $input): void
    {
        if ($input->remember === 'yes') {
            $this->authenticator->rememberLogin($input->username, $input->password);

            return;
        }

        $this->authenticator->login($input->username, $input->password);
    }

    /** @param MethodInvocation<ResourceObject> $invocation */
    private function logout(MethodInvocation $invocation): mixed
    {
        // ログアウトするとセッションから消えるので、先に取っておく
        $userId = $this->authenticator->isValid() ? $this->authenticator->getIdentity()->id : null;

        $this->authenticator->logout();

        $this->record($invocation, $userId, UserActivity::Logout, UserActivityResult::Success);

        $ro = $invocation->proceed();
        assert($ro instanceof ResourceObject);

        $ro->setRenderer(new NullRenderer());
        $ro->code = StatusCode::FOUND;
        $ro->headers = ['Location' => $this->authenticator->getUnauthRedirect() . '?logged_out'];
        $ro->view = '';
        $ro->body = [];

        return $ro;
    }

    /**
     * 入力されたユーザー名が実在するユーザーのものなら、その ID を返す
     *
     * ユーザー名の欄にパスワードを入れてしまうこともあるので、入力値そのものは記録しない
     */
    private function findUserId(string $username): int|null
    {
        return $this->userQuery->itemByUsername($username)?->id;
    }

    /** @param MethodInvocation<ResourceObject> $invocation */
    private function record(
        MethodInvocation $invocation,
        int|null $userId,
        UserActivity $activity,
        UserActivityResult $result,
    ): void {
        // クエリには POST された値（パスワードなど）が入るので付けない
        $uri = $invocation->getThis()->uri;

        $this->activityLogCommand->add(
            $userId,
            $activity,
            $result,
            "{$uri->scheme}://{$uri->host}{$uri->path}",
            $this->clientIpResolver->resolve() ?? '',
        );
    }
}
