<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\Admin\AdminEmailAddressCheckerInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use Override;

final readonly class AdminEmailAddressChecker implements AdminEmailAddressCheckerInterface
{
    public function __construct(
        private AdminQueryInterface $adminQuery,
    ) {
    }

    #[Override]
    public function exists(string $emailAddress): bool
    {
        return $this->adminQuery->itemByEmailAddress($emailAddress) !== null;
    }
}
