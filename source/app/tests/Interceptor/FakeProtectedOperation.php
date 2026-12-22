<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Interceptor;

use AppCore\Domain\AccessControl\Permission;
use MyVendor\MyProject\Annotation\RequiredPermission;

/** AdminAuthorization のテストで、権限が必要な操作として使う */
class FakeProtectedOperation
{
    #[RequiredPermission('settings', Permission::Write)]
    public function protectedOperation(): string
    {
        return 'done';
    }
}
