<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Entity;

final class AdminVerifiedEmailEntityFactory
{
    /** @param positive-int $id */
    public static function factory(
        int $id,
        string $password,
        string $displayName,
        int $version,
        string $emailAddress,
    ): AdminVerifiedEmailEntity {
        return new AdminVerifiedEmailEntity($id, $password, $displayName, $version, $emailAddress);
    }
}
