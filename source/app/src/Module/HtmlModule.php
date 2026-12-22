<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Module;

use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Presentation\Shared\AdminContext;
use BEAR\Package\AbstractAppModule;
use BEAR\Sunday\Extension\Error\ThrowableHandlerInterface;
use MyVendor\MyProject\Form\Admin as AdminForm;
use MyVendor\MyProject\Form\Customer as CustomerForm;
use MyVendor\MyProject\Provide\Error\HtmlThrowableHandler;
use MyVendor\MyProject\TemplateEngine\QiqCustomHelpers;
use MyVendor\MyProject\TemplateEngine\QiqModule;
use Override;
use Qiq\Helpers;
use Ray\AuraSessionModule\AuraSessionModule;
use Ray\WebFormModule\FormInterface;
use Ray\WebFormModule\WebFormModule;

use function getenv;
use function time;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class HtmlModule extends AbstractAppModule
{
    #[Override]
    protected function configure(): void
    {
        $this->install(new AuraSessionModule());
        $this->bind(Helpers::class)->to(QiqCustomHelpers::class);
        $this->install(
            new QiqModule(
                [$this->appMeta->appDir . '/var/qiq/template'],
                [
                    'cloudflareTurnstileSiteKey' => (string) getenv('CLOUDFLARE_TURNSTILE_SITE_KEY'),
                    'compiledTime' => time(),
                ],
            ),
        );
        $this->install(new WebFormModule());
        $this->install(new SessionAuthModule());
        $this->install(new CaptchaModule());
        $this->install(new ThrottlingModule());

        $this->admin();
        $this->customer();

        $this->bind(ThrowableHandlerInterface::class)->to(HtmlThrowableHandler::class);
    }

    private function admin(): void
    {
        //@formatter:off
        $this->bind(AdminContextInterface::class)->to(AdminContext::class);

        $this->bind(FormInterface::class)->annotatedWith('admin_code_verify_form')->to(AdminForm\AdminCodeVerifyForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_delete_form')->to(AdminForm\AdminDeleteForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_email_create_form')->to(AdminForm\AdminEmailCreateForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_forgot_password_form')->to(AdminForm\AdminForgotPasswordForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_join_form')->to(AdminForm\AdminJoinForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_login_form')->to(AdminForm\AdminLoginForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_password_confirm_form')->to(AdminForm\AdminPasswordConfirmForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_password_reset_form')->to(AdminForm\AdminPasswordResetForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_password_update_form')->to(AdminForm\AdminPasswordUpdateForm::class);
        $this->bind(FormInterface::class)->annotatedWith('admin_sign_up_form')->to(AdminForm\AdminSignUpForm::class);
        //@formatter:on
    }

    private function customer(): void
    {
        //@formatter:off
        $this->bind(FormInterface::class)->annotatedWith('user_login_form')->to(CustomerForm\UserLoginForm::class);

        $this->bind(FormInterface::class)->annotatedWith('user_upload_demo_form')->to(CustomerForm\UserUploadDemoForm::class);
        $this->bind(FormInterface::class)->annotatedWith('user_fieldset_demo_form')->to(CustomerForm\UserFieldsetDemoForm::class);
        $this->bind(FormInterface::class)->annotatedWith('user_multiple_demo_form')->to(CustomerForm\UserMultipleDemoForm::class);
        $this->bind(FormInterface::class)->annotatedWith('user_contact_demo_form')->to(CustomerForm\UserContactDemoForm::class);
        //@formatter:on
    }
}
