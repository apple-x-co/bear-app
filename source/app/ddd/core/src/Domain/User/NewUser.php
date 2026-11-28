<?php

declare(strict_types=1);

namespace AppCore\Domain\User;

use DateTimeImmutable;

/**
 * 未保存のユーザー
 *
 * 保存すると UserRepositoryInterface::add() が ID を持つ User を返す
 */
final readonly class NewUser
{
    public function __construct(
        public string $uid,
        public string $displayName,
        public string $username,
        public string $password,
        public bool $active,
        public DateTimeImmutable $signupDate,
    ) {
    }
}
