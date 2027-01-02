<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use Ray\MediaQuery\Annotation\DbQuery;

interface AdminRememberCommandInterface
{
    /** 管理者の Remember me のトークンをすべて削除し、発行済みの Cookie から復帰できないようにする */
    #[DbQuery('admins/admin_remember_delete_by_admin_id')]
    public function deleteByAdminId(int $adminId): void;
}
