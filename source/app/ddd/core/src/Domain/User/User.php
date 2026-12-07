<?php

declare(strict_types=1);

namespace AppCore\Domain\User;

use DateInterval;
use DateTimeImmutable;

final class User
{
    /**
     * リポジトリで保存したあとも previous は保存前の状態のまま残るので、保存したモデルは使い回さず、
     * もう一度変更して保存するときはリポジトリから読み込み直す
     *
     * @param positive-int $id
     * @param self|null    $previous 読み込んだときの状態。変更するメソッドを呼ぶと入り、リポジトリが差分更新に使う
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uid,
        public readonly string $displayName,
        public readonly string $username,
        public readonly string $password,
        public readonly bool $active,
        public readonly DateTimeImmutable $signupDate,
        public readonly DateTimeImmutable|null $leavedDate,
        public readonly DateTimeImmutable|null $purgeDate,
        public readonly DateTimeImmutable|null $lastLoggedInDate,
        public readonly DateTimeImmutable $createdDate,
        public readonly DateTimeImmutable $updatedDate,
        public readonly self|null $previous = null,
    ) {
    }

    /**
     * @param positive-int $id
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public static function reconstruct(
        int $id,
        string $uid,
        string $displayName,
        string $username,
        string $password,
        bool $active,
        DateTimeImmutable $signupDate,
        DateTimeImmutable|null $leavedDate,
        DateTimeImmutable|null $purgeDate,
        DateTimeImmutable|null $lastLoggedInDate,
        DateTimeImmutable $createdDate,
        DateTimeImmutable $updatedDate,
    ): self {
        return new self(
            $id,
            $uid,
            $displayName,
            $username,
            $password,
            $active,
            $signupDate,
            $leavedDate,
            $purgeDate,
            $lastLoggedInDate,
            $createdDate,
            $updatedDate,
        );
    }

    public function withUsername(string $username, DateTimeImmutable $updatedDate): self
    {
        return new self(
            $this->id,
            $this->uid,
            $this->displayName,
            $username,
            $this->password,
            $this->active,
            $this->signupDate,
            $this->leavedDate === null ? null : clone $this->leavedDate,
            $this->purgeDate === null ? null : clone $this->purgeDate,
            $this->lastLoggedInDate === null ? null : clone $this->lastLoggedInDate,
            $this->createdDate,
            $updatedDate,
            $this->previous ?? $this,
        );
    }

    public function withPassword(string $password, DateTimeImmutable $updatedDate): self
    {
        return new self(
            $this->id,
            $this->uid,
            $this->displayName,
            $this->username,
            $password,
            $this->active,
            $this->signupDate,
            $this->leavedDate === null ? null : clone $this->leavedDate,
            $this->purgeDate === null ? null : clone $this->purgeDate,
            $this->lastLoggedInDate === null ? null : clone $this->lastLoggedInDate,
            $this->createdDate,
            $updatedDate,
            $this->previous ?? $this,
        );
    }

    public function withLeave(DateTimeImmutable $leavedDate): self
    {
        $purgeDate = $leavedDate->add(new DateInterval('P10D'));

        return new self(
            $this->id,
            $this->uid,
            $this->displayName,
            $this->username,
            $this->password,
            false,
            $this->signupDate,
            $leavedDate,
            $purgeDate,
            $this->lastLoggedInDate,
            $this->createdDate,
            $this->updatedDate,
            $this->previous ?? $this,
        );
    }

    public function withLoggedIn(DateTimeImmutable $loggedInDate): self
    {
        return new self(
            $this->id,
            $this->uid,
            $this->displayName,
            $this->username,
            $this->password,
            $this->active,
            $this->signupDate,
            $this->leavedDate,
            $this->purgeDate,
            $loggedInDate,
            $this->createdDate,
            $this->updatedDate,
            $this->previous ?? $this,
        );
    }
}
