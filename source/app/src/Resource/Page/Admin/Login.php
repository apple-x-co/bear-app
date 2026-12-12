<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AuthenticationException;
use AppCore\Domain\Captcha\CaptchaException;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminLogin;
use MyVendor\MyProject\Annotation\CloudflareTurnstile;
use MyVendor\MyProject\Annotation\RateLimiter;
use MyVendor\MyProject\InputQuery\Admin\LoginUserInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[NoHttpCache]
class Login extends BaseAdminPage
{
    public function __construct(
        private readonly AdminAuthenticatorInterface $adminAuthenticator,
        #[Named('admin_login_form')]
        protected readonly FormInterface $form,
    ) {
        $this->body['form'] = $this->form;
    }

    public function onGet(): static
    {
        if ($this->adminAuthenticator->isValid()) {
            $this->renderer = new NullRenderer();
            $this->code = StatusCode::FOUND;
            $this->headers = [ResponseHeader::LOCATION => $this->adminAuthenticator->getAuthRedirect()];
        }

        return $this;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    #[FormValidation]
    #[CloudflareTurnstile]
    #[RateLimiter]
    #[AdminLogin]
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
     * Callback from AdminAuthentication
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function onPostAuthenticationFailed(AuthenticationException $authException): static
    {
        $this->body['authError'] = true;

        return $this;
    }

    /**
     * Callback from CloudflareTurnstileVerification
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function onCfTurnstileFailed(
        LoginUserInput $input,
        CaptchaException $captchaException,
    ): static {
        $this->body['captchaError'] = true;

        return $this;
    }
}
