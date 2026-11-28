<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

/**
 * 未保存の管理者
 *
 * 保存すると AdminRepositoryInterface::add() が ID を持つ Admin を返す
 */
final readonly class NewAdmin
{
    /** @param list<NewAdminEmail> $emails */
    public function __construct(
        public string $username,
        public string $password,
        public string $displayName,
        public bool $active,
        public array $emails,
    ) {
    }
}
