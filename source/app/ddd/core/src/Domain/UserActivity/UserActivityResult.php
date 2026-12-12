<?php

declare(strict_types=1);

namespace AppCore\Domain\UserActivity;

enum UserActivityResult: string
{
    case Success = 'success';
    case Failure = 'failure';
}
