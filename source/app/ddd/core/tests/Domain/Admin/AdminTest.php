<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AdminTest extends TestCase
{
    public function testMarkEmailAsVerified(): void
    {
        $admin = $this->createAdmin([
            new AdminEmail(1, 'test@example.com', null, new DateTimeImmutable(), new DateTimeImmutable()),
        ])->markEmailAsVerified('test@example.com');

        $this->assertInstanceOf(DateTimeImmutable::class, $admin->emails[0]->verifiedDate);
    }

    public function testAddEmail(): void
    {
        $admin = $this->createAdmin([])->addEmail(new NewAdminEmail('test@example.com'));

        $this->assertCount(1, $admin->emails);
        $this->assertInstanceOf(NewAdminEmail::class, $admin->emails[0]);
    }

    public function testRemoveEmail(): void
    {
        $adminEmail = new AdminEmail(1, 'test@example.com', null, new DateTimeImmutable(), new DateTimeImmutable());
        $otherEmail = new AdminEmail(2, 'other@example.com', null, new DateTimeImmutable(), new DateTimeImmutable());
        $admin = $this->createAdmin([$adminEmail, $otherEmail])->removeEmail($adminEmail);

        $this->assertSame([$otherEmail], $admin->emails);
    }

    public function testPreviousKeepsLoadedState(): void
    {
        $adminEmail = new AdminEmail(1, 'test@example.com', null, new DateTimeImmutable(), new DateTimeImmutable());
        $loaded = $this->createAdmin([$adminEmail]);

        $changed = $loaded
            ->addEmail(new NewAdminEmail('new@example.com'))
            ->removeEmail($adminEmail);

        $this->assertNull($loaded->previous);
        $this->assertSame($loaded, $changed->previous);
    }

    /** @param list<AdminEmail|NewAdminEmail> $emails */
    private function createAdmin(array $emails): Admin
    {
        return new Admin(
            1,
            'test',
            'password',
            'Example',
            true,
            $emails,
            new DateTimeImmutable(),
            new DateTimeImmutable(),
        );
    }
}
