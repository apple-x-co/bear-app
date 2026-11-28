<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;

final readonly class AdminEmail
{
    /** @param positive-int $id */
    public function __construct(
        public int $id,
        public string $emailAddress,
        public DateTimeImmutable|null $verifiedDate,
        public DateTimeImmutable $createdDate,
        public DateTimeImmutable $updatedDate,
    ) {
    }

    /** @param positive-int $id */
    public static function reconstruct(
        int $id,
        string $emailAddress,
        DateTimeImmutable|null $verifiedDate,
        DateTimeImmutable $createdDate,
        DateTimeImmutable $updatedDate,
    ): self {
        return new self(
            $id,
            $emailAddress,
            $verifiedDate,
            $createdDate,
            $updatedDate,
        );
    }

    /** 確認済みの場合は最初の確認日時を残す */
    public function verified(): self
    {
        if ($this->verifiedDate !== null) {
            return $this;
        }

        return new self(
            $this->id,
            $this->emailAddress,
            new DateTimeImmutable(),
            $this->createdDate,
            $this->updatedDate,
        );
    }
}
