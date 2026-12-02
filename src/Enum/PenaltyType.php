<?php

declare(strict_types=1);

namespace App\Enum;

enum PenaltyType: string
{
    case LATE = 'LATE';
    case LOSS = 'LOSS';
    case DAMAGE = 'DAMAGE';
}
