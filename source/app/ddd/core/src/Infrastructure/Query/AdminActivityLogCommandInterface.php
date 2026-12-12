<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use AppCore\Domain\AdminActivity\AdminActivity;
use AppCore\Domain\AdminActivity\AdminActivityResult;
use DateTimeInterface;
use Ray\MediaQuery\Annotation\DbQuery;

interface AdminActivityLogCommandInterface
{
    #[DbQuery('admins/admin_activity_log_add')]
    public function add(
        int|null $adminId,
        AdminActivity $activity,
        AdminActivityResult $result,
        string $resourceUri,
        string $remoteIp,
        DateTimeInterface|null $createdDate = null,
    ): void;
}
