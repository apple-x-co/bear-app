<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use AppCore\Domain\UserActivity\UserActivity;
use AppCore\Domain\UserActivity\UserActivityResult;
use DateTimeInterface;
use Ray\MediaQuery\Annotation\DbQuery;

interface UserActivityLogCommandInterface
{
    #[DbQuery('users/user_activity_log_add')]
    public function add(
        int|null $userId,
        UserActivity $activity,
        UserActivityResult $result,
        string $resourceUri,
        string $remoteIp,
        DateTimeInterface|null $createdDate = null,
    ): void;
}
