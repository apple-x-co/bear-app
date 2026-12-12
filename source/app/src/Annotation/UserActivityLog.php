<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Annotation;

use AppCore\Domain\UserActivity\UserActivity;
use Attribute;

/**
 * ユーザーの活動ログを記録する
 *
 * #[FormValidation] などの入力チェックより下、#[Transactional] より上に書く
 * （入力エラーを記録しないため、ロールバックで失敗の記録が消えないため）
 * ログイン・ログアウトは UserAuthentication が記録するので付けない
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class UserActivityLog
{
    public function __construct(
        public readonly UserActivity $activity,
    ) {
    }
}
