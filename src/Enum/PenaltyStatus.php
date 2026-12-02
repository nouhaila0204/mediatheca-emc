<?php

declare(strict_types=1);

namespace App\Enum;

enum PenaltyStatus: string
{
    case UNPAID = 'UNPAID';
    case PAID = 'PAID';
    case WAIVED = 'WAIVED';

    public function label(): string
    {
        return match ($this) {
            self::UNPAID => 'Impayée',
            self::PAID => 'Réglée',
            self::WAIVED => 'Remise',
        };
    }
}
