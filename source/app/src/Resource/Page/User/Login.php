<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\User;

use AppCore\Domain\Auth\AuthenticationException;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use MyVendor\MyProject\Annotation\RateLimiter;
use MyVendor\MyProject\Annotation\UserLogin;
use MyVendor\MyProject\InputQuery\Customer\LoginUserInput;
use MyVendor\MyProject\Resource\Page\BaseUserPage;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;

/** @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない */
#[NoHttpCache]
class Login extends BaseUserPage
{
    public function __construct(
        #[Named('user_login_form')]
        protected readonly FormInterface $form,
    ) {
        $this->body['form'] = $this->form;
    }

    public function onGet(): static
    {
        return $this;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    #[FormValidation]
    #[RateLimiter]
    #[UserLogin]
    public function onPost(
        #[Input]
        LoginUserInput $input,
    ): static {
        // login success !!

        return $this;
    }

    public function onPostValidationFailed(): static
    {
        return $this;
    }

    /**
     * Callback from UserAuthentication
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function onPostAuthenticationFailed(AuthenticationException $authException): static
    {
        $this->body['authException'] = $authException;

        return $this;
    }
}
