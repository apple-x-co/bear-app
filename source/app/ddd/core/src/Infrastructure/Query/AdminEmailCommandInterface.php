<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use DateTimeInterface;
use Ray\MediaQuery\Annotation\DbQuery;
use Ray\MediaQuery\Result\AffectedRows;
use Ray\MediaQuery\Result\InsertedRow;

interface AdminEmailCommandInterface
{
    #[DbQuery('admins/admin_email_add')]
    public function add(
        int $adminId,
        string $emailAddress,
        DateTimeInterface|null $createdDate = null,
        DateTimeInterface|null $updatedDate = null,
    ): InsertedRow;

    #[DbQuery('admins/admin_email_verified')]
    public function verified(
        int $id,
        DateTimeInterface $verifiedDate,
        DateTimeInterface|null $updatedDate = null,
    ): AffectedRows;

    #[DbQuery('admins/admin_email_delete')]
    public function delete(int $id): AffectedRows;
}
