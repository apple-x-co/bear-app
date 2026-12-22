<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Module;

use BEAR\Sunday\Extension\Error\ThrowableHandlerInterface;
use MyVendor\MyProject\Provide\Error\AppThrowableHandler;
use MyVendor\MyProject\Provide\Error\ExceptionStatusMapper;
use Override;
use Ray\Di\AbstractModule;

final class AppErrorModule extends AbstractModule
{
    #[Override]
    protected function configure(): void
    {
        // true のとき、エラー応答に例外のメッセージ（内部の URI やクラス名を含む）を出さず、ステータスの説明だけにする。
        // 開発中はデバッグのために出し、ProdModule で true にする
        $this->bind()->annotatedWith('error_hide_message')->toInstance(false);
        $this->bind(ExceptionStatusMapper::class);
        $this->bind(ThrowableHandlerInterface::class)->to(AppThrowableHandler::class);
    }
}
