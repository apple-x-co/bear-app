<?php

declare(strict_types=1);

namespace AppCore\Domain\AdminActivity;

/** 管理者の活動ログに記録する操作 */
enum AdminActivity: string
{
    case Login = 'login';
    case Logout = 'logout';
    case PasswordConfirm = 'password_confirm';
    case PasswordUpdate = 'password_update';
    case Delete = 'delete';
    case EmailAdd = 'email_add';
    case EmailDelete = 'email_delete';
}
