<?php

declare(strict_types=1);

namespace App\Enum;

enum ReservationStatus: string
{
    case WAITING = 'WAITING';
    case IN_TRANSFER = 'IN_TRANSFER';
    case READY = 'READY';
    case COLLECTED = 'COLLECTED';
    case EXPIRED = 'EXPIRED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::WAITING => 'En attente',
            self::IN_TRANSFER => 'En transfert',
            self::READY => 'Prête',
            self::COLLECTED => 'Retirée',
            self::EXPIRED => 'Expirée',
            self::CANCELLED => 'Annulée',
        };
    }
}
