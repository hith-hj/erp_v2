<?php

declare(strict_types=1);

namespace App\Enums;

enum DatabaseStatus: string
{
    case PROVISIONING = 'provisioning';
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';
    case MIGRATING = 'migrating';
    case SUSPENDED = 'suspended';
    case FAILED = 'failed';
    case DELETING = 'deleting';
}
