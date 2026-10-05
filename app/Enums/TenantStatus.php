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

    /**
     * Statuses this one may move to.
     *
     * Three statuses are absent on purpose because they belong to a pipeline
     * rather than to an operator, and a second owner for the same transition is
     * how two writers end up disagreeing about a row's state:
     *
     *  - `provisioning` is entered by {@see \App\Actions\Tenants\CreateTenant}
     *    and left by {@see \App\Services\Database\TenantProvisioner} on success
     *    or failure;
     *  - `deleting` and `deleted` are owned end-to-end by
     *    {@see \App\Actions\Tenants\DeleteTenant}.
     *
     * That leaves the operator with one switch — `active` ⇄ `suspended` — plus
     * recovery from a tenant the provisioner abandoned as `failed`.
     *
     * @return array<int, self>
     */
    public static function transitionsFrom(self $from): array
    {
        return match ($from) {
            self::PROVISIONING, self::DELETING, self::DELETED => [],
            self::ACTIVE => [self::SUSPENDED],
            self::SUSPENDED => [self::ACTIVE],
            self::FAILED => [self::ACTIVE],
        };
    }

    /**
     * Whether moving from this status to `$to` is allowed.
     */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to, self::transitionsFrom($this), true);
    }
}
