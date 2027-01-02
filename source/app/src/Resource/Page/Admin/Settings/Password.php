<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin\Settings;

use AppCore\Application\Admin\UpdateAdminPasswordInputData;
use AppCore\Application\Admin\UpdateAdminPasswordUseCase;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\AdminActivity\AdminActivity;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AuthenticationException;
use AppCore\Domain\Auth\PasswordIncorrect;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminActivityLog;
use MyVendor\MyProject\Annotation\AdminGuard;
use MyVendor\MyProject\Annotation\AdminPasswordProtect;
use MyVendor\MyProject\Annotation\RequiredPermission;
use MyVendor\MyProject\InputQuery\Admin\UpdatePasswordInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 */
#[NoHttpCache]
class Password extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        private readonly AdminAuthenticatorInterface $adminAuthenticator,
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        #[Named('admin_password_update_form')]
        protected readonly FormInterface $form,
        private readonly LanguageInterface $language,
        private readonly UpdateAdminPasswordUseCase $updateAdminPasswordUseCase,
    ) {
        $this->body['form'] = $this->form;
    }

    #[AdminGuard]
    #[AdminPasswordProtect]
    #[RequiredPermission('settings', Permission::Read)]
    public function onGet(): static
    {
        return $this;
    }

    #[FormValidation]
    #[AdminGuard]
    #[AdminPasswordProtect]
    #[AdminActivityLog(AdminActivity::PasswordUpdate)]
    public function onPost(
        #[Input]
        UpdatePasswordInput $input,
    ): static {
        $userName = $this->adminAuthenticator->getUserName();
        $adminId = $this->adminAuthenticator->getUserId();
        if ($userName === null || $adminId === null) {
            return $this;
        }

        try {
            $this->adminAuthenticator->verifyPassword(
                $userName,
                $input->oldPassword,
            );
        } catch (Throwable $throwable) {
            return $this->onPostPasswordNotMatched(
                new PasswordIncorrect(
                    $throwable->getMessage(),
                    (int) $throwable->getCode(),
                    $throwable->getPrevious(),
                ),
            );
        }

        $this->updateAdminPasswordUseCase->execute(
            new UpdateAdminPasswordInputData(
                $adminId,
                $userName,
                $input->password,
            ),
        );

        // パスワードが変わるとログイン中のセッションはすべて無効になるので、本人のセッションは新しいパスワードでログインし直して続ける
        $this->adminAuthenticator->login($userName, $input->password);

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/settings/index'),
        ]; // 注意：フォームがある画面に戻るとフラッシュメッセージが表示されない
        $this->context->setFlashMessage($this->language->get('admin.password.updated'));

        return $this;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    public function onPostValidationFailed(): static
    {
        return $this;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    public function onPostPasswordNotMatched(AuthenticationException $authException): static
    {
        $this->body['authError'] = true;

        return $this;
    }
}
