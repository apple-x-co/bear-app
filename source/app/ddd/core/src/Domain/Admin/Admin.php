<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;

use function array_any;
use function array_filter;
use function array_map;
use function array_values;

final class Admin
{
    /**
     * リポジトリで保存したあとも previous は保存前の状態のまま残るので、保存したモデルは使い回さず、
     * もう一度変更して保存するときはリポジトリから読み込み直す
     *
     * @param positive-int                   $id
     * @param list<AdminEmail|NewAdminEmail> $emails
     * @param self|null                      $previous 読み込んだときの状態。変更するメソッドを呼ぶと入り、リポジトリが差分更新に使う
     */
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $password,
        public readonly string $displayName,
        public readonly bool $active,
        public readonly array $emails,
        public readonly DateTimeImmutable $createdDate,
        public readonly DateTimeImmutable $updatedDate,
        public readonly self|null $previous = null,
    ) {
    }

    /**
     * @param positive-int     $id
     * @param list<AdminEmail> $emails
     */
    public static function reconstruct(
        int $id,
        string $username,
        string $password,
        string $displayName,
        bool $active,
        array $emails,
        DateTimeImmutable $createdDate,
        DateTimeImmutable $updatedDate,
    ): self {
        return new self(
            $id,
            $username,
            $password,
            $displayName,
            $active,
            $emails,
            $createdDate,
            $updatedDate,
        );
    }

    public function markEmailAsVerified(string $emailAddress): self
    {
        $emails = array_map(
            static fn (AdminEmail|NewAdminEmail $item): AdminEmail|NewAdminEmail => $item->emailAddress === $emailAddress ? $item->verified() : $item,
            $this->emails,
        );

        return new self(
            $this->id,
            $this->username,
            $this->password,
            $this->displayName,
            $this->active,
            $emails,
            clone $this->createdDate,
            clone $this->updatedDate,
            $this->previous ?? $this,
        );
    }

    /** @throws AdminEmailAlreadyExistsException */
    public function addEmail(NewAdminEmail $adminEmail): self
    {
        foreach ($this->emails as $email) {
            if ($email->emailAddress === $adminEmail->emailAddress) {
                throw new AdminEmailAlreadyExistsException($adminEmail->emailAddress);
            }
        }

        return new self(
            $this->id,
            $this->username,
            $this->password,
            $this->displayName,
            $this->active,
            [...$this->emails, $adminEmail],
            clone $this->createdDate,
            clone $this->updatedDate,
            $this->previous ?? $this,
        );
    }

    /** @throws VerifiedAdminEmailRequiredException */
    public function removeEmail(AdminEmail $adminEmail): self
    {
        $emails = array_values(
            array_filter(
                $this->emails,
                static fn (AdminEmail|NewAdminEmail $item): bool => ! ($item instanceof AdminEmail && $item->id === $adminEmail->id),
            ),
        );

        $hasVerifiedEmail = array_any(
            $emails,
            static fn (AdminEmail|NewAdminEmail $item): bool => $item->verifiedDate !== null,
        );
        if ($adminEmail->verifiedDate !== null && ! $hasVerifiedEmail) {
            throw new VerifiedAdminEmailRequiredException($adminEmail->emailAddress);
        }

        return new self(
            $this->id,
            $this->username,
            $this->password,
            $this->displayName,
            $this->active,
            $emails,
            clone $this->createdDate,
            clone $this->updatedDate,
            $this->previous ?? $this,
        );
    }
}
