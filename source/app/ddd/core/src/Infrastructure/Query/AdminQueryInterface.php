<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use AppCore\Infrastructure\Entity\AdminEntity;
use AppCore\Infrastructure\Entity\AdminEntityFactory;
use AppCore\Infrastructure\Entity\AdminVerifiedEmailEntity;
use AppCore\Infrastructure\Entity\AdminVerifiedEmailEntityFactory;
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

    /** 未確認のアドレスも対象にする（アドレスの重複を確認するため） */
    #[DbQuery('admins/admin_item_by_email', type: 'row', factory: AdminEntityFactory::class)]
    public function itemByEmailAddress(string $emailAddress): AdminEntity|null;

    /**
     * 確認済みのアドレスだけを対象にする（パスワードリセットで、本人のものと確認できていないアドレスを使わせないため）
     *
     * DB の照合順序によっては、アクセント記号や大文字・小文字だけが違うアドレス（exámple.com と example.com など）でも見つかる。
     * 呼び出し側で、登録されているアドレス（emailAddress）と一致するかを確かめる
     */
    #[DbQuery('admins/admin_item_by_verified_email', type: 'row', factory: AdminVerifiedEmailEntityFactory::class)]
    public function itemByVerifiedEmailAddress(string $emailAddress): AdminVerifiedEmailEntity|null;
}
