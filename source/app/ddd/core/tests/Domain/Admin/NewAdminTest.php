<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class NewAdminTest extends TestCase
{
    public function testConstruct(): void
    {
        $newAdmin = new NewAdmin('test', 'password', 'Example', true, [
            new NewAdminEmail('test@example.com', new DateTimeImmutable()),
            new NewAdminEmail('other@example.com'),
        ]);

        $this->assertCount(2, $newAdmin->emails);
    }

    public function testThrowsWhenEmailAlreadyExists(): void
    {
        $this->expectException(AdminEmailAlreadyExistsException::class);
        new NewAdmin('test', 'password', 'Example', true, [
            new NewAdminEmail('test@example.com', new DateTimeImmutable()),
            new NewAdminEmail('test@example.com'),
        ]);
    }

    public function testThrowsWhenNoVerifiedEmail(): void
    {
        $this->expectException(VerifiedAdminEmailRequiredException::class);
        new NewAdmin('test', 'password', 'Example', true, [
            new NewAdminEmail('test@example.com'),
        ]);
    }

    public function testThrowsWhenNoEmail(): void
    {
        $this->expectException(VerifiedAdminEmailRequiredException::class);
        new NewAdmin('test', 'password', 'Example', true, []);
    }
}
