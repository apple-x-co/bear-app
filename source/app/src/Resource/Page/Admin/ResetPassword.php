<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\ResetAdminPasswordInputData;
use AppCore\Application\Admin\ResetAdminPasswordUseCase;
use AppCore\Application\Admin\VerifyPasswordResetUrlInputData;
use AppCore\Application\Admin\VerifyPasswordResetUrlUseCase;
use AppCore\Domain\Encrypter\EncrypterException;
use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\InvalidSignatureException;
use AppCore\Domain\UrlSignature\UsedSignatureException;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Form\ExtendedForm;
use MyVendor\MyProject\InputQuery\Admin\ResetPasswordInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\AuraSqlModule\Annotation\Transactional;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;

use function assert;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[NoHttpCache]
class ResetPassword extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly ErrorNoticeStoreInterface $errorNoticeStore,
        #[Named('admin_password_reset_form')]
        protected readonly FormInterface $form,
        private readonly VerifyPasswordResetUrlUseCase $verifyPasswordResetUrlUseCase,
        private readonly ResetAdminPasswordUseCase $resetAdminPasswordUseCase,
    ) {
        $this->body['form'] = $this->form;
    }

    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function onGet(
        #[Input]
        string $signature,
    ): static {
        try {
            $this->verifyPasswordResetUrlUseCase->execute(
                new VerifyPasswordResetUrlInputData($signature),
            );
        } catch (ExpiredSignatureException) {
            return $this->redirectToError('admin.reset_password.expired');
        } catch (UsedSignatureException) {
            return $this->redirectToError('admin.reset_password.used');
        } catch (EncrypterException | InvalidSignatureException) {
            return $this->redirectToError('admin.reset_password.decrypt_error');
        }

        assert($this->form instanceof ExtendedForm);
        $this->form->fill(['signature' => $signature]);

        return $this;
    }

    /** @SuppressWarnings("PHPMD.LongVariable") */
    #[FormValidation]
    #[Transactional]
    public function onPost(
        #[Input]
        ResetPasswordInput $input,
    ): static {
        // #[Transactional] の中で catch するが、どの例外も DB を更新する前か、更新が 0 行だったときに投げられるので、途中まで書き込まれることはない
        try {
            $this->resetAdminPasswordUseCase->execute(
                new ResetAdminPasswordInputData(
                    $input->password,
                    $input->signature,
                ),
            );
        } catch (ExpiredSignatureException) {
            return $this->redirectToError('admin.reset_password.expired');
        } catch (UsedSignatureException) {
            return $this->redirectToError('admin.reset_password.used');
        } catch (EncrypterException | InvalidSignatureException) {
            return $this->redirectToError('admin.reset_password.decrypt_error');
        }

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/login'),
        ]; // 注意：フォームがある画面に戻るとフラッシュメッセージが表示されない

        return $this;
    }

    public function onPostValidationFailed(): static
    {
        return $this;
    }

    /** エラー画面に移動する。エラー画面からは Forgot password に戻れる */
    private function redirectToError(string $message): static
    {
        $id = $this->errorNoticeStore->add(
            new ErrorNotice($message, 'Forgot password', (string) $this->adminUriBuilder->build('/forgot-password')),
        );

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/error', ['id' => $id]),
        ];

        return $this;
    }
}
