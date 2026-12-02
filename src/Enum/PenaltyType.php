<?php

declare(strict_types=1);

namespace App\Enum;

enum PenaltyType: string
{
    case LATE = 'LATE';
    case LOSS = 'LOSS';
    case DAMAGE = 'DAMAGE';

    public function label(): string
    {
        return match ($this) {
            self::LATE => 'Retard',
            self::LOSS => 'Perte',
            self::DAMAGE => 'Détérioration',
        };
    }
}
