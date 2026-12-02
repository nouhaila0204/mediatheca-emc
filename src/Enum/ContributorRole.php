<?php

declare(strict_types=1);

namespace App\Enum;

enum ContributorRole: string
{
    case AUTHOR = 'AUTHOR';
    case TRANSLATOR = 'TRANSLATOR';
    case ILLUSTRATOR = 'ILLUSTRATOR';

    public function label(): string
    {
        return match ($this) {
            self::AUTHOR => 'Auteur',
            self::TRANSLATOR => 'Traducteur',
            self::ILLUSTRATOR => 'Illustrateur',
        };
    }
}
