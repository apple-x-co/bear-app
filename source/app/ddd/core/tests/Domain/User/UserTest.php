<?php

declare(strict_types=1);

namespace AppCore\Domain\User;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function testPreviousKeepsLoadedState(): void
    {
        $loaded = new User(
            1,
            'uid',
            'Example',
            'test',
            'password',
            true,
            new DateTimeImmutable(),
            null,
            null,
            null,
            new DateTimeImmutable(),
            new DateTimeImmutable(),
        );

        $changed = $loaded
            ->withLoggedIn(new DateTimeImmutable())
            ->withUsername('changed', new DateTimeImmutable());

        $this->assertNull($loaded->previous);
        $this->assertSame($loaded, $changed->previous);
    }
}
