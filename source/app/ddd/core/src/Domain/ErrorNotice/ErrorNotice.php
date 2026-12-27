<?php

declare(strict_types=1);

namespace AppCore\Domain\ErrorNotice;

/** エラー画面に表示する案内 */
final readonly class ErrorNotice
{
    /** @param string $message 翻訳キー */
    public function __construct(
        public string $message,
        public string $returnName,
        public string $returnUrl,
    ) {
    }
}
