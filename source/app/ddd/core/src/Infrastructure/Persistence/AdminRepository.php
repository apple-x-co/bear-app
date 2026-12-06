<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Persistence;

use AppCore\Domain\Admin\Admin;
use AppCore\Domain\Admin\AdminEmail;
use AppCore\Domain\Admin\AdminNotFoundException;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Admin\NewAdmin;
use AppCore\Domain\Admin\NewAdminEmail;
use AppCore\Exception\RuntimeException;
use AppCore\Infrastructure\Entity\AdminEmailEntity;
use AppCore\Infrastructure\Entity\AdminEntity;
use AppCore\Infrastructure\Query\AdminCommandInterface;
use AppCore\Infrastructure\Query\AdminEmailCommandInterface;
use AppCore\Infrastructure\Query\AdminEmailQueryInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use DateTimeImmutable;
use Override;

use function array_map;
use function ctype_digit;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class AdminRepository implements AdminRepositoryInterface
{
    public function __construct(
        private AdminCommandInterface $adminCommand,
        private AdminEmailCommandInterface $adminEmailCommand,
        private AdminEmailQueryInterface $adminEmailQuery,
        private AdminQueryInterface $adminQuery,
    ) {
    }

    #[Override]
    public function findById(int $id): Admin
    {
        $adminEntity = $this->adminQuery->item($id);
        if ($adminEntity === null) {
            throw new AdminNotFoundException((string) $id);
        }

        $adminEmailEntities = $this->adminEmailQuery->list($adminEntity->id);

        return $this->entityToModel($adminEntity, $adminEmailEntities);
    }

    /**
     * @param list<AdminEmailEntity> $adminEmailEntities
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function entityToModel(AdminEntity $adminEntity, array $adminEmailEntities): Admin
    {
        $adminEmails = array_map(
            static fn (AdminEmailEntity $item) => AdminEmail::reconstruct(
                $item->id,
                $item->emailAddress,
                $item->verifiedDate,
                $item->createdDate,
                $item->updatedDate,
            ),
            $adminEmailEntities,
        );

        return Admin::reconstruct(
            $adminEntity->id,
            $adminEntity->username,
            $adminEntity->password,
            $adminEntity->displayName,
            (bool) $adminEntity->active,
            $adminEmails,
            $adminEntity->createdDate,
            $adminEntity->updatedDate,
        );
    }

    #[Override]
    public function add(NewAdmin $newAdmin): Admin
    {
        $insertedRow = $this->adminCommand->add(
            $newAdmin->username,
            $newAdmin->password,
            $newAdmin->displayName,
            $newAdmin->active ? 1 : 0,
        );

        $adminId = $insertedRow->id;
        if ($adminId === null || ! ctype_digit($adminId)) {
            throw new RuntimeException('Invalid admin id');
        }

        foreach ($newAdmin->emails as $email) {
            $this->addEmail((int) $adminId, $email);
        }

        return $this->findById((int) $adminId);
    }

    /**
     * 読み込んだときの状態（previous）と比べて、変わった分だけ書き込む
     *
     * - previous が null: 変更なしとして何もしない
     * - admins: username / displayName / active のどれかが変わったときだけ更新
     * - NewAdminEmail: 追加
     * - AdminEmail: 未確認から確認済みになったものだけ更新
     * - previous にあって今はない AdminEmail: 削除
     */
    #[Override]
    public function update(Admin $admin): void
    {
        $previous = $admin->previous;
        if ($previous === null) {
            return;
        }

        $this->updateAdmin($admin, $previous);
        $this->updateEmails($admin, $previous);
    }

    private function updateAdmin(Admin $admin, Admin $previous): void
    {
        if (
            $admin->username === $previous->username
            && $admin->displayName === $previous->displayName
            && $admin->active === $previous->active
        ) {
            return;
        }

        $effectedRows = $this->adminCommand->update(
            $admin->id,
            $admin->username,
            $admin->displayName,
            $admin->active ? 1 : 0,
        );
        if ($effectedRows->isAffected()) {
            return;
        }

        throw new RuntimeException('Failed to update admin record');
    }

    private function updateEmails(Admin $admin, Admin $previous): void
    {
        $previousEmails = $this->savedEmailsById($previous);

        foreach ($admin->emails as $email) {
            if ($email instanceof NewAdminEmail) {
                $this->addEmail($admin->id, $email);

                continue;
            }

            $before = $previousEmails[$email->id] ?? null;
            unset($previousEmails[$email->id]);

            if ($before === null || $before->verifiedDate !== null || $email->verifiedDate === null) {
                continue;
            }

            $this->verifyEmail($email->id, $email->verifiedDate);
        }

        foreach ($previousEmails as $before) {
            $this->deleteEmail($before->id);
        }
    }

    /**
     * 保存済みの AdminEmail（NewAdminEmail を除く）を id をキーにして返す
     *
     * @return array<int, AdminEmail>
     */
    private function savedEmailsById(Admin $admin): array
    {
        $emails = [];
        foreach ($admin->emails as $email) {
            if (! ($email instanceof AdminEmail)) {
                continue;
            }

            $emails[$email->id] = $email;
        }

        return $emails;
    }

    private function addEmail(int $adminId, NewAdminEmail $email): void
    {
        $insertedRow = $this->adminEmailCommand->add($adminId, $email->emailAddress);

        if (! ($email->verifiedDate instanceof DateTimeImmutable)) {
            return;
        }

        $adminEmailId = $insertedRow->id;
        if ($adminEmailId === null || ! ctype_digit($adminEmailId)) {
            throw new RuntimeException('Invalid admin email id');
        }

        $this->verifyEmail((int) $adminEmailId, $email->verifiedDate);
    }

    private function verifyEmail(int $id, DateTimeImmutable $verifiedDate): void
    {
        $affectedRows = $this->adminEmailCommand->verified($id, $verifiedDate);
        if ($affectedRows->isAffected()) {
            return;
        }

        throw new RuntimeException('Failed to update admin email record');
    }

    private function deleteEmail(int $id): void
    {
        $affectedRows = $this->adminEmailCommand->delete($id);
        if ($affectedRows->isAffected()) {
            return;
        }

        throw new RuntimeException('Failed to delete admin email record');
    }
}
