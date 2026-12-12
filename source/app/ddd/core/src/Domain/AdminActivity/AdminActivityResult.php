<?php

declare(strict_types=1);

namespace AppCore\Domain\AdminActivity;

enum AdminActivityResult: string
{
    case Success = 'success';
    case Failure = 'failure';
}
