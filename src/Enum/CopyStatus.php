<?php

declare(strict_types=1);

namespace App\Enum;

enum CopyStatus: string
{
    case AVAILABLE = 'AVAILABLE';
    case BORROWED = 'BORROWED';
    case RESERVED = 'RESERVED';
    case IN_TRANSFER = 'IN_TRANSFER';
    case LOST = 'LOST';
    case DAMAGED = 'DAMAGED';
}
