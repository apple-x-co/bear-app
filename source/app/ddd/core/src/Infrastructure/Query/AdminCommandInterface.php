<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use DateTimeInterface;
use Ray\MediaQuery\Annotation\DbQuery;
use Ray\MediaQuery\Result\AffectedRows;
use Ray\MediaQuery\Result\InsertedRow;

interface AdminCommandInterface
{
    #[DbQuery('admins/admin_add')]
    public function add(
        string $username,
        string $password,
        string $displayName,
        int $active,
        DateTimeInterface|null $createdDate = null,
        DateTimeInterface|null $updatedDate = null,
    ): InsertedRow;

    #[DbQuery('admins/admin_update')]
    public function update(
        int $id,
        string $username,
        string $displayName,
        int $active,
        DateTimeInterface|null $updatedDate = null,
    ): AffectedRows;
}
