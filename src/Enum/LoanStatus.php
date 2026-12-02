<?php

declare(strict_types=1);

namespace App\Enum;

enum LoanStatus: string
{
    case ACTIVE = 'ACTIVE';
    case RETURNED = 'RETURNED';
    case LOST = 'LOST';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::RETURNED => 'Rendu',
            self::LOST => 'Perdu',
        };
    }
}
