<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

interface AdminRepositoryInterface
{
    public function findById(int $id): Admin;

    public function add(NewAdmin $newAdmin): Admin;

    /** 同じインスタンスを 2 回渡さない（追加したメールをもう一度登録しようとして失敗する）。保存後も変更を続けるときは findById() で読み直す */
    public function update(Admin $admin): void;
}
