<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin\Settings;

use AppCore\Application\Admin\AddAdminEmailInputData;
use AppCore\Application\Admin\AddAdminEmailUseCase;
use AppCore\Application\Admin\GetAdminInputData;
use AppCore\Application\Admin\GetAdminUseCase;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\Admin\AdminEmailAlreadyExistsException;
use AppCore\Domain\AdminActivity\AdminActivity;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminActivityLog;
use MyVendor\MyProject\Annotation\AdminGuard;
use MyVendor\MyProject\Annotation\RequiredPermission;
use MyVendor\MyProject\InputQuery\Admin\CreateEmailInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\AuraSqlModule\Annotation\Transactional;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[NoHttpCache]
class Emails extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        private readonly AddAdminEmailUseCase $addAdminEmailUseCase,
        private readonly AdminAuthenticatorInterface $adminAuthenticator,
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly GetAdminUseCase $getAdminUseCase,
        #[Named('admin_email_create_form')]
        protected readonly FormInterface $form,
        private readonly LanguageInterface $language,
    ) {
        $this->body['form'] = $this->form;
    }

    #[AdminGuard]
    #[RequiredPermission('settings', Permission::Read)]
    public function onGet(): static
    {
        $adminId = $this->adminAuthenticator->getUserId();
        if ($adminId === null) {
            return $this;
        }

        $outputData = $this->getAdminUseCase->execute(
            new GetAdminInputData($adminId),
        );

        $this->body['admin'] = $outputData->admin;

        return $this;
    }

    /** onPostValidationFailed() でも管理者の情報を読み込むので、入力チェックより先にログインを確認する */
    #[AdminGuard]
    #[FormValidation]
    #[AdminActivityLog(AdminActivity::EmailAdd)]
    #[Transactional]
    public function onPost(
        #[Input]
        CreateEmailInput $input,
    ): static {
        $adminId = $this->adminAuthenticator->getUserId();
        if ($adminId === null) {
            return $this;
        }

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/settings/index'),
        ]; // 注意：フォームがある画面に戻るとフラッシュメッセージが表示されない

        try {
            $this->addAdminEmailUseCase->execute(
                new AddAdminEmailInputData(
                    $adminId,
                    $input->emailAddress,
                ),
            );
        } catch (AdminEmailAlreadyExistsException) {
            $this->context->setFlashMessage($this->language->get('admin.email.already_exists'));

            return $this;
        }

        $this->context->setFlashMessage($this->language->get('admin.email.created'));

        return $this;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    public function onPostValidationFailed(): static
    {
        $adminId = $this->adminAuthenticator->getUserId();
        if ($adminId === null) {
            return $this;
        }

        $outputData = $this->getAdminUseCase->execute(
            new GetAdminInputData($adminId),
        );

        $this->body['admin'] = $outputData->admin;

        return $this;
    }
}
