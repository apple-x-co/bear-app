<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\VerifyAdminEmailInputData;
use AppCore\Application\Admin\VerifyAdminEmailUseCase;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Encrypter\EncrypterException;
use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\InvalidSignatureException;
use AppCore\Domain\UrlSignature\WrongEmailVerifyException;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use BEAR\Resource\NullRenderer;
use Koriym\HttpConstants\ResponseHeader;
use Koriym\HttpConstants\StatusCode;
use MyVendor\MyProject\Annotation\AdminGuard;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;
use Ray\AuraSqlModule\Annotation\Transactional;
use Ray\AuraSqlModule\Annotation\WriteConnection;
use Ray\InputQuery\Attribute\Input;

/**
 * @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[NoHttpCache]
class EmailVerify extends BaseAdminPage
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        private readonly AdminAuthenticatorInterface $adminAuthenticator,
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly ErrorNoticeStoreInterface $errorNoticeStore,
        private readonly LanguageInterface $language,
        private readonly VerifyAdminEmailUseCase $verifyAdminEmailUseCase,
    ) {
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    #[AdminGuard]
    #[WriteConnection]
    #[Transactional]
    public function onGet(
        #[Input]
        string $signature,
    ): static {
        // #[Transactional] の中で catch するが、どの例外も DB を更新する前に投げられるので、途中まで書き込まれることはない
        try {
            $this->verifyAdminEmailUseCase->execute(
                new VerifyAdminEmailInputData(
                    (int) $this->adminAuthenticator->getUserId(),
                    $signature,
                ),
            );
        } catch (ExpiredSignatureException) {
            return $this->redirectToError('admin.email_verify.expired');
        } catch (EncrypterException | InvalidSignatureException) {
            return $this->redirectToError('admin.email_verify.decrypt_error');
        } catch (WrongEmailVerifyException) {
            return $this->redirectToError('admin.email_verify.wrong_email');
        }

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/settings/index'),
        ]; // 注意：フォームがある画面に戻るとフラッシュメッセージが表示されない
        $this->context->setFlashMessage($this->language->get('admin.email.verified'));

        return $this;
    }

    /** エラー画面に移動する。エラー画面からは Eメールアドレスの設定に戻れる */
    private function redirectToError(string $message): static
    {
        $id = $this->errorNoticeStore->add(
            new ErrorNotice($message, 'Emails', (string) $this->adminUriBuilder->build('/settings/emails')),
        );

        $this->renderer = new NullRenderer();
        $this->code = StatusCode::SEE_OTHER;
        $this->headers = [
            ResponseHeader::LOCATION => (string) $this->adminUriBuilder->build('/error', ['id' => $id]),
        ];

        return $this;
    }
}
