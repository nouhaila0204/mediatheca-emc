<?php

declare(strict_types=1);

namespace App\Enum;

enum LoanStatus: string
{
    case ACTIVE = 'ACTIVE';
    case RETURNED = 'RETURNED';
    case LOST = 'LOST';
}
