<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Domain\UrlSignature\UsedSignatureException;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use DateTimeImmutable;

final readonly class VerifyPasswordResetUrlUseCase
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        private AdminQueryInterface $adminQuery,
        private UrlSignatureEncrypterInterface $urlSignatureEncrypter,
    ) {
    }

    public function execute(VerifyPasswordResetUrlInputData $inputData): void
    {
        $urlSignature = $this->urlSignatureEncrypter->decrypt($inputData->signature, PasswordResetUrlSignature::class);
        if ($urlSignature->expiresDate < new DateTimeImmutable()) {
            throw new ExpiredSignatureException();
        }

        // 登録されていないアドレスや未確認のアドレスでもエラーにしない。画面の動きから登録状況が分からないようにする
        $adminEntity = $this->adminQuery->itemByVerifiedEmailAddress($urlSignature->address);
        if ($adminEntity === null || $adminEntity->emailAddress !== $urlSignature->address) {
            return;
        }

        if (! $urlSignature->matches($adminEntity->password)) {
            throw new UsedSignatureException();
        }
    }
}
