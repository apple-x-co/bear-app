<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use AppCore\Exception\RuntimeException;

/** 管理者がすでに持っているEメールアドレスを追加しようとした */
final class AdminEmailAlreadyExistsException extends RuntimeException
{
}
