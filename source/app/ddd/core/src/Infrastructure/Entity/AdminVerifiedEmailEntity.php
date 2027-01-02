<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Entity;

final readonly class AdminVerifiedEmailEntity
{
    /**
     * @param positive-int $id           管理者の ID
     * @param string       $emailAddress 登録されているアドレス（検索に使ったアドレスと同じとは限らない）
     */
    public function __construct(
        public int $id,
        public string $password,
        public string $displayName,
        public int $version,
        public string $emailAddress,
    ) {
    }
}
