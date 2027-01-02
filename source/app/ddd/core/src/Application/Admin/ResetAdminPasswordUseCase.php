<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Domain\UrlSignature\UsedSignatureException;
use AppCore\Infrastructure\Query\AdminPasswordResetCommandInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use AppCore\Infrastructure\Query\AdminRememberCommandInterface;
use DateTimeImmutable;
use Ray\Di\Di\Named;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ResetAdminPasswordUseCase
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        #[Named('admin')]
        private AddressInterface $adminAddress,
        private AdminQueryInterface $adminQuery,
        private AdminPasswordResetCommandInterface $adminPasswordReset,
        private AdminRememberCommandInterface $adminRememberCommand,
        private PasswordHasherInterface $passwordHasher,
        #[Named('SMTP')]
        private TransportInterface $transport,
        private UrlSignatureEncrypterInterface $urlSignatureEncrypter,
    ) {
    }

    public function execute(ResetAdminPasswordInputData $inputData): void
    {
        $urlSignature = $this->urlSignatureEncrypter->decrypt($inputData->signature, PasswordResetUrlSignature::class);
        $now = new DateTimeImmutable();
        if ($urlSignature->expiresDate < $now) {
            throw new ExpiredSignatureException();
        }

        $adminEntity = $this->adminQuery->itemByVerifiedEmailAddress($urlSignature->address);
        if ($adminEntity === null || $adminEntity->emailAddress !== $urlSignature->address) {
            return;
        }

        if (! $urlSignature->matches($adminEntity->password)) {
            throw new UsedSignatureException();
        }

        // 確認してから更新するまでの間に、同じ URL の別の送信が先に更新していれば 0 行になる
        $affectedRows = ($this->adminPasswordReset)(
            $adminEntity->id,
            $this->passwordHasher->hash($inputData->password),
            $adminEntity->version,
        );
        if (! $affectedRows->isAffected()) {
            throw new UsedSignatureException();
        }

        $this->adminRememberCommand->deleteByAdminId($adminEntity->id);

        $this->transport->send(
            (new Email())
                ->setFrom($this->adminAddress)
                ->setTo([new Address($urlSignature->address)])
                ->setTemplateId('admin_password_reset')
                ->setTemplateVars(['displayName' => $adminEntity->displayName]),
        );
    }
}
