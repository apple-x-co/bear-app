<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use AppCore\Infrastructure\Entity\AdminEntity;
use AppCore\Infrastructure\Entity\AdminEntityFactory;
use Ray\MediaQuery\Annotation\DbQuery;

interface AdminQueryInterface
{
    #[DbQuery('admins/admin_item', type: 'row', factory: AdminEntityFactory::class)]
    public function item(int $id): AdminEntity|null;

    #[DbQuery('admins/admin_item_by_username', type: 'row', factory: AdminEntityFactory::class)]
    public function itemByUsername(string $username): AdminEntity|null;

    /**
     * パスワードハッシュなどを取らずに ID だけを取る（活動ログで、ログインに失敗したアカウントを特定するため）
     *
     * @return array{id: int|string}|null
     */
    #[DbQuery('admins/admin_id_by_username', type: 'row')]
    public function idByUsername(string $username): array|null;

    #[DbQuery('admins/admin_item_by_email', type: 'row', factory: AdminEntityFactory::class)]
    public function itemByEmailAddress(string $emailAddress): AdminEntity|null;
}
