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

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Disponible',
            self::BORROWED => 'Emprunté',
            self::RESERVED => 'Réservé',
            self::IN_TRANSFER => 'En transfert',
            self::LOST => 'Perdu',
            self::DAMAGED => 'Abîmé',
        };
    }
}
