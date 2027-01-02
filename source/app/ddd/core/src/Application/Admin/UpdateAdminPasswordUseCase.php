<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\AdminPasswordUpdaterInterface;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\LoggerInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use Ray\Di\Di\Named;
use Throwable;

final readonly class UpdateAdminPasswordUseCase
{
    public function __construct(
        #[Named('admin')]
        private AddressInterface $adminAddress,
        private AdminPasswordUpdaterInterface $adminPasswordUpdater,
        private AdminRepositoryInterface $adminRepository,
        private PasswordHasherInterface $passwordHasher,
        #[Named('admin')]
        private LoggerInterface $logger,
        #[Named('SMTP')]
        private TransportInterface $transport,
    ) {
    }

    public function execute(UpdateAdminPasswordInputData $inputData): void
    {
        // 操作している本人の端末の Remember me も無効になる。ログイン中のセッションもすべて無効になるので、本人のセッションを続けるには呼び出し側でログインし直す
        $this->adminPasswordUpdater->update(
            $inputData->adminId,
            $this->passwordHasher->hash($inputData->password),
        );

        $admin = $this->adminRepository->findById($inputData->adminId);
        foreach ($admin->emails as $adminEmail) {
            if ($adminEmail->verifiedDate === null) {
                continue;
            }

            try {
                $this->transport->send(
                    (new Email())
                        ->setFrom($this->adminAddress)
                        ->setTo([new Address($adminEmail->emailAddress, $admin->username)])
                        ->setTemplateId('admin_password_updated')
                        ->setTemplateVars(['displayName' => $admin->displayName]),
                );
            } catch (Throwable $throwable) {
                $this->logger->log((string) $throwable);
            }
        }
    }
}
