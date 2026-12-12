<?php

declare(strict_types=1);

namespace AppCore\Domain\UserActivity;

/** ユーザーの活動ログに記録する操作 */
enum UserActivity: string
{
    case Login = 'login';
    case Logout = 'logout';
}
