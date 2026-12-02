<?php

declare(strict_types=1);

namespace App\Enum;

enum DocumentType: string
{
    case BOOK = 'BOOK';
    case COMIC = 'COMIC';
    case DVD = 'DVD';

    public function label(): string
    {
        return match ($this) {
            self::BOOK => 'Livre',
            self::COMIC => 'Bande dessinée',
            self::DVD => 'DVD',
        };
    }
}
