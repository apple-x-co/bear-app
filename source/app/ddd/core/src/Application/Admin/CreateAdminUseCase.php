<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\AccessControl\Access;
use AppCore\Domain\AccessControl\Permission;
use AppCore\Domain\Admin\AdminEmailAddressCheckerInterface;
use AppCore\Domain\Admin\AdminEmailAlreadyExistsException;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Admin\NewAdmin;
use AppCore\Domain\Admin\NewAdminEmail;
use AppCore\Domain\AdminPermission\AdminPermission;
use AppCore\Domain\AdminPermission\AdminPermissionRepositoryInterface;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\UrlSignature\ExpiredSignatureException;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use DateTimeImmutable;
use Ray\Di\Di\Named;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class CreateAdminUseCase
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        #[Named('admin')]
        private AddressInterface $adminAddress,
        private AdminEmailAddressCheckerInterface $adminEmailAddressChecker,
        private AdminPermissionRepositoryInterface $adminPermissionRepository,
        private AdminRepositoryInterface $adminRepository,
        private PasswordHasherInterface $passwordHasher,
        #[Named('SMTP')]
        private TransportInterface $smtpTransport,
        #[Named('queue')]
        private TransportInterface $queueTransport,
        private UrlSignatureEncrypterInterface $urlSignatureEncrypter,
    ) {
    }

    /** @throws AdminEmailAlreadyExistsException 登録コードを送ったあとに、別の管理者が同じアドレスを使い始めた. */
    public function execute(CreateAdminInputData $inputData): void
    {
        $urlSignature = $this->urlSignatureEncrypter->decrypt($inputData->signature);
        $now = new DateTimeImmutable();
        if ($urlSignature->expiresDate < $now) {
            throw new ExpiredSignatureException();
        }

        if ($this->adminEmailAddressChecker->exists($urlSignature->address)) {
            throw new AdminEmailAlreadyExistsException($urlSignature->address);
        }

        $admin = $this->adminRepository->add(
            new NewAdmin(
                $inputData->username,
                $this->passwordHasher->hash($inputData->password),
                $inputData->displayName,
                true,
                [new NewAdminEmail($urlSignature->address, new DateTimeImmutable())],
            ),
        );

        foreach (AdminPermission::DEFAULT_RESOURCE_NAMES as $resourceName) {
            $this->adminPermissionRepository->store(
                new AdminPermission(
                    $admin->id,
                    Access::Allow,
                    $resourceName,
                    Permission::Read,
                ),
            );
        }

        $this->queueTransport->send(
            (new Email())
                ->setFrom($this->adminAddress)
                ->setTo([new Address($urlSignature->address, $inputData->displayName)])
                ->setTemplateId('admin_welcome')
                ->setTemplateVars(['displayName' => $inputData->displayName])
                ->setScheduleDate(new DateTimeImmutable()),
        );

        $this->smtpTransport->send(
            (new Email())
                ->setFrom($this->adminAddress)
                ->setTo([new Address($urlSignature->address, $inputData->displayName)])
                ->setTemplateId('admin_sign_up')
                ->setTemplateVars(['displayName' => $inputData->displayName]),
        );
    }
}
