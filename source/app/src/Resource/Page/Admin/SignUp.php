<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\CreateAdminInputData;
use AppCore\Application\Admin\CreateAdminUseCase;
use AppCore\Application\Admin\VerifyUrlSignatureInputData;
use AppCore\Application\Admin\VerifyUrlSignatureUseCase;
use AppCore\Domain\Admin\AdminEmailAlreadyExistsException;
use AppCore\Domain\Encrypter\EncrypterException;
use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\InvalidSignatureException;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Form\ExtendedForm;
use MyVendor\MyProject\InputQuery\Admin\SignUpInput;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\AuraSqlModule\Annotation\Transactional;
use Ray\Di\Di\Named;
use Ray\InputQuery\Attribute\Input;
use Ray\WebFormModule\Annotation\FormValidation;
use Ray\WebFormModule\FormInterface;
use Throwable;

use function assert;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[NoHttpCache]
class SignUp extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly CreateAdminUseCase $createAdminUseCase,
        private readonly ErrorNoticeStoreInterface $errorNoticeStore,
        private readonly VerifyUrlSignatureUseCase $verifyUrlSignatureUseCase,
        #[Named('admin_sign_up_form')]
        protected readonly FormInterface $form,
    ) {
        $this->body['form'] = $this->form;
    }

    public function onGet(
        #[Input]
        string $signature,
    ): static {
        try {
            $this->verifyUrlSignatureUseCase->execute(
                new VerifyUrlSignatureInputData($signature),
            );
        } catch (ExpiredSignatureException) {
            return $this->redirectToError('admin.sign_up.expired');
        } catch (Throwable) {
            return $this->redirectToError('admin.sign_up.decrypt_error');
        }

        assert($this->form instanceof ExtendedForm);
        $this->form->fill(['signature' => $signature]);

        return $this;
    }

    #[FormValidation]
    #[Transactional]
    public function onPost(
        #[Input]
        SignUpInput $input,
    ): static {
        try {
            $this->createAdminUseCase->execute(
                new CreateAdminInputData(
                    $input->username,
                    $input->displayName,
                    $input->password,
                    $input->signature,
                ),
            );
        } catch (ExpiredSignatureException) {
            return $this->redirectToError('admin.sign_up.expired');
        } catch (EncrypterException | InvalidSignatureException) {
            return $this->redirectToError('admin.sign_up.decrypt_error');
        } catch (AdminEmailAlreadyExistsException) {
            return $this->redirectToError('admin.sign_up.email_already_exists');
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

    /** エラー画面に移動する。エラー画面からは Join に戻れる */
    private function redirectToError(string $message): static
    {
        $id = $this->errorNoticeStore->add(
            new ErrorNotice($message, 'Join', (string) $this->adminUriBuilder->build('/join')),
        );

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/error', ['id' => $id]),
        ];

        return $this;
    }
}
