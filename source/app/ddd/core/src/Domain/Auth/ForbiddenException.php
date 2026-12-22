<?php

declare(strict_types=1);

namespace AppCore\Domain\Auth;

use AppCore\Exception\RuntimeException;

/**
 * アクセス制御で操作が許可されなかった
 *
 * HTTP とは関係のないドメインの事実。Presentation 層（ExceptionStatusMapper）が 403 にする。
 */
final class ForbiddenException extends RuntimeException
{
}
