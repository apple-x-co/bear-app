<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use Ray\MediaQuery\Annotation\DbQuery;
use Ray\MediaQuery\Result\AffectedRows;
use SensitiveParameter;

interface AdminPasswordResetCommandInterface
{
    /** 楽観ロック。読み込んだときの $version のままのときだけ更新する。0 行なら、ほかの処理が先に更新している */
    #[DbQuery('admins/admin_password_reset_command')]
    public function __invoke(
        int $id,
        #[SensitiveParameter]
        string $password,
        int $version,
    ): AffectedRows;
}
