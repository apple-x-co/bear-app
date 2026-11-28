<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

/** Eメールアドレスがいずれかの管理者に使われているかを確かめる（集約の外にまたがるルールのため、ドメインサービスにする） */
interface AdminEmailAddressCheckerInterface
{
    public function exists(string $emailAddress): bool;
}
