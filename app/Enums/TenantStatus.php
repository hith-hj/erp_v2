<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantStatus: string
{
    case PROVISIONING = 'provisioning';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case FAILED = 'failed';
    case DELETING = 'deleting';
    case DELETED = 'deleted';

    /**
     * Statuses that allow a tenant to authenticate and operate.
     *
     * @return array<int, self>
     */
    public static function authenticatable(): array
    {
        return [self::ACTIVE];
    }
}
