<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin\Settings\Emails;

use AppCore\Application\Admin\DeleteAdminEmailInputData;
use AppCore\Application\Admin\DeleteAdminEmailUseCase;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\Admin\VerifiedAdminEmailRequiredException;
use AppCore\Domain\AdminActivity\AdminActivity;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminActivityLog;
use MyVendor\MyProject\Annotation\AdminGuard;
use MyVendor\MyProject\Annotation\RequiredPermission;
use MyVendor\MyProject\InputQuery\Admin\DeleteEmailInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\AuraSqlModule\Annotation\Transactional;
use Ray\InputQuery\Attribute\Input;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class Delete extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        private readonly AdminAuthenticatorInterface $adminAuthenticator,
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly DeleteAdminEmailUseCase $deleteAdminEmailUseCase,
        private readonly LanguageInterface $language,
    ) {
    }

    #[AdminGuard]
    #[RequiredPermission('settings', Permission::Read)]
    #[AdminActivityLog(AdminActivity::EmailDelete)]
    #[Transactional]
    public function onPost(
        #[Input]
        DeleteEmailInput $input,
    ): static {
        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/settings/index'),
        ]; // 注意：フォームがある画面に戻るとフラッシュメッセージが表示されない

        try {
            $this->deleteAdminEmailUseCase->execute(
                new DeleteAdminEmailInputData(
                    (int) $this->adminAuthenticator->getUserId(),
                    $input->id,
                ),
            );
        } catch (VerifiedAdminEmailRequiredException) {
            $this->context->setFlashMessage($this->language->get('admin.email.last_verified'));

            return $this;
        }

        $this->context->setFlashMessage($this->language->get('admin.email.deleted'));

        return $this;
    }
}
