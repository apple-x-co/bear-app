<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use DateTimeInterface;
use Ray\MediaQuery\Annotation\DbQuery;
use Ray\MediaQuery\Result\AffectedRows;
use Ray\MediaQuery\Result\InsertedRow;

interface UserCommandInterface
{
    /** @SuppressWarnings("PHPMD.ExcessiveParameterList") */
    #[DbQuery('users/user_add')]
    public function add(
        string $uid,
        string $displayName,
        string $username,
        string $password,
        int $active,
        DateTimeInterface|null $signupDate,
        DateTimeInterface|null $leavedDate,
        DateTimeInterface|null $purgeDate,
        DateTimeInterface|null $lastLoggedInDate,
        DateTimeInterface|null $createdDate = null,
        DateTimeInterface|null $updatedDate = null,
    ): InsertedRow;

    /** @SuppressWarnings("PHPMD.ExcessiveParameterList") */
    #[DbQuery('users/user_update')]
    public function update(
        int $id,
        string $displayName,
        string $username,
        string $password,
        int $active,
        DateTimeInterface|null $signupDate,
        DateTimeInterface|null $leavedDate,
        DateTimeInterface|null $purgeDate,
        DateTimeInterface|null $lastLoggedInDate,
        DateTimeInterface|null $updatedDate = null,
    ): AffectedRows;

    #[DbQuery('users/user_delete')]
    public function delete(int $id): AffectedRows;
}
