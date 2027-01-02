<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use SensitiveParameter;

interface AdminPasswordUpdaterInterface
{
    /** パスワードを更新し、発行済みの Remember me のトークンをすべて無効にする */
    public function update(
        int $adminId,
        #[SensitiveParameter]
        string $hashedPassword,
    ): void;
}
