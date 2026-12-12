<?php

declare(strict_types=1);

namespace AppCore\Attribute;

use Attribute;
use Ray\Di\Di\Qualifier;

/** X-Forwarded-For を信頼するか（環境変数 TRUST_X_FORWARDED_FOR） */
#[Attribute(Attribute::TARGET_PARAMETER)]
#[Qualifier]
final class TrustXForwardedFor
{
}
