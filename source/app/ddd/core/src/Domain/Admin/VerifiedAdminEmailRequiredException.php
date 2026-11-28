<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use AppCore\Exception\RuntimeException;

/** 確認済みのEメールアドレスが 1 件もなくなる（パスワードリセットなどの連絡先がなくなるため、1 件以上必要） */
final class VerifiedAdminEmailRequiredException extends RuntimeException
{
}
