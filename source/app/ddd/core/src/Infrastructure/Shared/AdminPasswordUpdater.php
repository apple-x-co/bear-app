<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\Admin\AdminPasswordUpdaterInterface;
use AppCore\Infrastructure\Query\AdminPasswordUpdateInterface;
use AppCore\Infrastructure\Query\AdminRememberCommandInterface;
use Override;
use Ray\AuraSqlModule\Annotation\Transactional;
use SensitiveParameter;

/** @psalm-suppress ClassMustBeFinal #[Transactional] の AOP が継承して織り込むため final にしない */
class AdminPasswordUpdater implements AdminPasswordUpdaterInterface
{
    public function __construct(
        private readonly AdminPasswordUpdateInterface $adminPasswordUpdate,
        private readonly AdminRememberCommandInterface $adminRememberCommand,
    ) {
    }

    /** メール送信などの遅い処理で行ロックを長く持たないよう、2 つの書き込みだけをトランザクションにする */
    #[Override]
    #[Transactional]
    public function update(
        int $adminId,
        #[SensitiveParameter]
        string $hashedPassword,
    ): void {
        ($this->adminPasswordUpdate)($adminId, $hashedPassword);
        $this->adminRememberCommand->deleteByAdminId($adminId);
    }
}
