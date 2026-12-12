<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Annotation;

use AppCore\Domain\AdminActivity\AdminActivity;
use Attribute;

/**
 * 管理者の活動ログを記録する
 *
 * #[FormValidation] などの入力チェックより下、#[Transactional] より上に書く
 * （入力エラーを記録しないため、ロールバックで失敗の記録が消えないため）
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class AdminActivityLog
{
    public function __construct(
        public readonly AdminActivity $activity,
    ) {
    }
}
