<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Actions\Databases\ProvisionOperationalDatabase;
use App\Actions\Databases\ProvisionPrimaryDatabase;
use App\DTO\CreateTenantDTO;
use App\Enums\TenantStatus;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\Role;
use App\Models\Primary\User as PrimaryUser;
use App\Models\Primary\UserDatabaseAccess;
use Throwable;

final class DatabaseProvisioner
{
    public function __construct(
        private PrimaryDatabaseManager $primaryManager,
        private OperationalDatabaseManager $operationalManager,
        private ProvisionPrimaryDatabase $provisionPrimaryDatabase,
        private ProvisionOperationalDatabase $provisionOperationalDatabase,
    ) {}

    /**
     * Run the full provisioning pipeline for a tenant.
     *
     * Steps (Spec §20):
     *  1. tenant created in PROVISIONING state by CreateTenant (caller)
     *  2. resolve plan limits
     *  3. verify plan permits at least one operational database
     *  4. create primary database → migrate → seed
     *  5. create default operational database → migrate → seed
     *  6. create admin user (super-admin) + assign admin role
     *  7. grant admin access to the default operational database
     *  8. set size_bytes on the operational database record
     *  9. set tenant status = ACTIVE
     *
     * On any failure the tenant is marked FAILED and the exception is
     * re-thrown. A partially-provisioned tenant is never marked ACTIVE.
     */
    public function provision(Tenant $tenant, CreateTenantDTO $dto): void
    {
        try {
            $plan = $this->resolvePlan($tenant);

            // Step 3 — verify the plan permits at least one operational database
            // and that the projected size fits within the total quota. Kept
            // inside the try block so a plan failure also marks FAILED (Spec
            // §20: never mark a partially provisioned tenant active).
            $projectedSizeMb = $this->estimateInitialOperationalSizeMb();
            $this->operationalManager->checkPlanLimits($tenant, $projectedSizeMb);

            // Steps 4–6 — provision the primary database (create + migrate +
            // seed roles/permissions/settings).
            $this->provisionPrimaryDatabase->handle($tenant, $dto);

            // Steps 7–10 — provision the default operational database
            // (create + migrate + seed materials), refresh its recorded size.
            $defaultOp = $this->provisionOperationalDatabase->handle(
                $tenant,
                $dto,
                isDefault: true,
            );

            // Steps 11–12 — create the super-admin user, assign the admin
            // role, and grant access to the default operational database.
            $admin = $this->createAdminUser($tenant, $dto);
            $this->assignAdminRole($admin);
            $this->grantAdminAccess($admin, $defaultOp);

            // Steps 13–14 — the operational manager already refreshed size_bytes
            // in handle(); mark the tenant ACTIVE.
            $tenant->update(['status' => TenantStatus::ACTIVE]);
        } catch (Throwable $e) {
            $tenant->update(['status' => TenantStatus::FAILED]);
            throw $e;
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Internals
    // ─────────────────────────────────────────────────────────────────────

    private function resolvePlan(Tenant $tenant): Plan
    {
        $plan = $tenant->plan()->first();

        if ($plan === null) {
            throw new TenantException(
                'No plan assigned to tenant ['.$tenant->id.']',
            );
        }

        return $plan;
    }

    private function estimateInitialOperationalSizeMb(): float
    {
        // A fresh SQLite operational database with the standard migrations
        // and three seed materials is well under 1 MB.  Using 1 MB as a
        // conservative upper bound keeps the size check permissive for any
        // realistic plan while still rejecting absurdly small quotas.
        return 1.0;
    }

    private function createAdminUser(Tenant $tenant, CreateTenantDTO $dto): PrimaryUser
    {
        $errors = $dto->errors();

        if (isset($errors['adminPassword']) || isset($errors['adminEmail'])) {
            throw new TenantException(
                'Invalid tenant admin credentials: '.implode(', ', $errors)
            );
        }

        return PrimaryUser::create([
            'name' => 'Tenant Admin',
            'email' => $dto->adminEmail,
            'password' => $dto->adminPassword,
        ]);
    }

    private function assignAdminRole(PrimaryUser $admin): void
    {
        $adminRole = Role::where('name', 'admin')->firstOrCreate([
            'name' => 'admin',
        ]);
        $admin->roles()->attach($adminRole);
    }

    private function grantAdminAccess(PrimaryUser $admin, TenantDatabase $defaultOp): void
    {
        UserDatabaseAccess::create([
            'user_id' => $admin->id,
            'tenant_database_id' => $defaultOp->id,
        ]);
    }
}
