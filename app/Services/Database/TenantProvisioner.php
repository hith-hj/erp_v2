<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Actions\Databases\ProvisionTenantDatabase;
use App\Actions\Users\CreateTenantAdmin;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\UserDatabaseAccess;
use Throwable;

/**
 * The tenant provisioning pipeline.
 *
 * This is the *whole* workflow in one readable list. Each step delegates to a
 * single-purpose collaborator, so no step reimplements provisioning itself:
 *
 *  1. confirm the plan exists and permits one more operational database,
 *  2. provision the primary database   (schema + RBAC + settings),
 *  3. provision the default operational database (schema + sample data),
 *  4. create the tenant's super-admin and grant it the default operational database,
 *  5. publish the tenant as `active`.
 *
 * On any failure the tenant is marked `failed` and the exception is re-thrown.
 * A partially-provisioned tenant is never marked active.
 */
final class TenantProvisioner
{
    /**
     * A fresh SQLite operational database with the standard migrations and
     * sample materials is well under 1 MB. Using 1 MB as a conservative upper
     * bound keeps the check permissive for any realistic plan while still
     * rejecting an absurdly small quota.
     */
    private const PROJECTED_OPERATIONAL_SIZE_MB = 1.0;

    public function __construct(
        private DatabaseLimitGuard $limits,
        private ProvisionTenantDatabase $provisionDatabase,
        private CreateTenantAdmin $createAdmin,
    ) {}

    public function provision(Tenant $tenant, CreateTenantDTO $dto): void
    {
        try {
            // The subscription is resolved (and fails closed if missing) before any
            // resource is created.
            $this->limits->assertCanProvision($tenant, self::PROJECTED_OPERATIONAL_SIZE_MB);

            $this->provisionDatabase->handle(
                $tenant,
                DatabaseType::PRIMARY,
                $this->driver($dto->primaryDriver),
            );

            $default = $this->provisionDatabase->handle(
                $tenant,
                DatabaseType::OPERATIONAL,
                $tenant->fresh()->operational_database_driver,
                isDefault: true,
            );
            $this->limits->assertUsageWithinLimits($tenant);

            $this->grantDefaultAccess($tenant, $dto, $default);

            $tenant->update(['status' => TenantStatus::ACTIVE]);
        } catch (Throwable $e) {
            $tenant->update(['status' => TenantStatus::FAILED]);

            throw $e;
        }
    }

    private function grantDefaultAccess(
        Tenant $tenant,
        CreateTenantDTO $dto,
        TenantDatabase $default,
    ): void {
        $admin = $this->createAdmin->handle($dto, $tenant);

        UserDatabaseAccess::create([
            'user_id' => $admin->id,
            'tenant_database_id' => $default->id,
        ]);
    }

    private function driver(string $driver): DatabaseDriver
    {
        return DatabaseDriver::tryFrom($driver) ?? DatabaseDriver::SQLITE;
    }
}
