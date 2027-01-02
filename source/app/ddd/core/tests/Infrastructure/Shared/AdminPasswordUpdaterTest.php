<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Infrastructure\Query\AdminPasswordUpdateInterface;
use AppCore\Infrastructure\Query\AdminRememberCommandInterface;
use PHPUnit\Framework\TestCase;

final class AdminPasswordUpdaterTest extends TestCase
{
    public function testUpdatesPasswordAndDeletesRememberTokens(): void
    {
        $adminPasswordUpdate = $this->createMock(AdminPasswordUpdateInterface::class);
        $adminPasswordUpdate->expects($this->once())->method('__invoke')->with(1, 'new-hash');
        $adminRememberCommand = $this->createMock(AdminRememberCommandInterface::class);
        $adminRememberCommand->expects($this->once())->method('deleteByAdminId')->with(1);

        (new AdminPasswordUpdater($adminPasswordUpdate, $adminRememberCommand))->update(1, 'new-hash');
    }
}
