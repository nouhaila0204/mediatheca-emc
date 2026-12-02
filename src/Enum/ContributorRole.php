<?php

declare(strict_types=1);

namespace App\Enum;

enum ContributorRole: string
{
    case AUTHOR = 'AUTHOR';
    case TRANSLATOR = 'TRANSLATOR';
    case ILLUSTRATOR = 'ILLUSTRATOR';
}
