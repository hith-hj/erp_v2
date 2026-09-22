<?php

declare(strict_types=1);

namespace App\Enums;

enum DatabaseType: string
{
    case PRIMARY = 'primary';
    case OPERATIONAL = 'operational';
}
