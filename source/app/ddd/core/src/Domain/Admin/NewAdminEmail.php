<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;

/**
 * 未保存の管理者 E メール
 *
 * 保存すると AdminRepositoryInterface が ID を持つ AdminEmail として読み直す
 */
final readonly class NewAdminEmail
{
    public function __construct(
        public string $emailAddress,
        public DateTimeImmutable|null $verifiedDate = null,
    ) {
    }

    /** 確認済みの場合は最初の確認日時を残す */
    public function verified(): self
    {
        if ($this->verifiedDate !== null) {
            return $this;
        }

        return new self($this->emailAddress, new DateTimeImmutable());
    }
}
