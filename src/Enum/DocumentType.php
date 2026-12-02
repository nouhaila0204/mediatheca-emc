<?php

declare(strict_types=1);

namespace App\Enum;

enum DocumentType: string
{
    case BOOK = 'BOOK';
    case COMIC = 'COMIC';
    case DVD = 'DVD';
}
