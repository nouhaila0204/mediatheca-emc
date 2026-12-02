<?php

declare(strict_types=1);

namespace App\Enum;

enum TransferStatus: string
{
    case REQUESTED = 'REQUESTED';
    case IN_TRANSIT = 'IN_TRANSIT';
    case RECEIVED = 'RECEIVED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::REQUESTED => 'Demandé',
            self::IN_TRANSIT => 'En transit',
            self::RECEIVED => 'Reçu',
            self::CANCELLED => 'Annulé',
        };
    }
}
