<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\AdminEmail;
use AppCore\Domain\Admin\AdminRepositoryInterface;

final readonly class DeleteAdminEmailUseCase
{
    public function __construct(
        private AdminRepositoryInterface $adminRepository,
    ) {
    }

    public function execute(DeleteAdminEmailInputData $inputData): void
    {
        $admin = $this->adminRepository->findById($inputData->adminId);

        foreach ($admin->emails as $email) {
            if ($email instanceof AdminEmail && $email->id === $inputData->adminEmailId) {
                $this->adminRepository->update($admin->removeEmail($email));

                break;
            }
        }
    }
}
