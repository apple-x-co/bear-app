<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AdminEmailTest extends TestCase
{
    public function testVerified(): void
    {
        $adminEmail = (new AdminEmail(1, 'test@example.com', null, new DateTimeImmutable(), new DateTimeImmutable()))->verified();

        $this->assertInstanceOf(DateTimeImmutable::class, $adminEmail->verifiedDate);
    }

    public function testVerifiedKeepsFirstVerifiedDate(): void
    {
        $verifiedDate = new DateTimeImmutable('2026-01-01 00:00:00');
        $adminEmail = new AdminEmail(1, 'test@example.com', $verifiedDate, new DateTimeImmutable(), new DateTimeImmutable());

        $this->assertSame($verifiedDate, $adminEmail->verified()->verifiedDate);
    }
}
