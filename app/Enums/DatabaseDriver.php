<?php

declare(strict_types=1);

namespace App\Enums;

enum DatabaseDriver: string
{
    case MYSQL = 'mysql';
    case SQLITE = 'sqlite';
}
