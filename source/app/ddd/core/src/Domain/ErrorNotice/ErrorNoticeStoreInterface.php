<?php

declare(strict_types=1);

namespace AppCore\Domain\ErrorNotice;

interface ErrorNoticeStoreInterface
{
    /** 案内を保存し、取り出すための ID を返す */
    public function add(ErrorNotice $errorNotice): string;

    /** 案内を取り出す。再読み込みでも表示できるように、取り出しても消さない */
    public function find(string $id): ErrorNotice|null;
}
