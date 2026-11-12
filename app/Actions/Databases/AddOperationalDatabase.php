<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Database\DatabaseLimitGuard;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Add an operational database to a tenant that already exists.
 *
 * This is the one supported way to grow a tenant: it backs both the central UI
 * and `tenant:database:add`, and it also absorbs the grant-a-user-access
 * capability that previously required a separate action.
 *
 * The order of operations is the point of this class:
 *
 *  1. lock the tenant row, so two concurrent adds cannot both pass the cap,
 *  2. enforce the plan count/size cap — *before* anything is created, so a
 *     tenant at its limit is left completely untouched (fail closed),
 *  3. demote the previous default, preserving the "at most one default per
 *     tenant" invariant that RequireOperationalDatabase relies on,
 *  4. provision through the shared primitive,
 *  5. optionally grant a tenant user access to the new operational database.
 *
 * A failure at any point rolls the central registry back. External side
 * effects (files, schemas) are addressed by the tenant-level teardown in
 * {@see \App\Actions\Tenants\DeleteTenant}.
 */
final class AddOperationalDatabase
{
    public function __construct(
        private DatabaseLimitGuard $limits,
        private ProvisionTenantDatabase $provisioner,
    ) {}

    /**
     * @param  DatabaseDriver  $driver  driver for the new operational database.
     * @param  string|null  $name  optional display name.
     * @param  bool  $isDefault  make this the tenant default,
     *                           demoting the previous default.
     * @param  PrimaryUser|null  $grantAccessTo  grant this tenant user access
     *                                           to the new operational database.
     */
    public function handle(
        Tenant $tenant,
        DatabaseDriver $driver = DatabaseDriver::SQLITE,
        ?string $name = null,
        bool $isDefault = false,
        ?PrimaryUser $grantAccessTo = null,
        ?Closure $initialize = null,
        bool $seed = true,
    ): TenantDatabase {
        if ($grantAccessTo !== null) {
            // Verified before the lock is taken so a foreign user fails fast
            // instead of queueing behind a concurrent provisioning run.
            $this->assertUserBelongsToTenant($tenant, $grantAccessTo);
        }

        $database = null;
        $previousConnection = config('database.connections.operational');
        try {
            return DB::connection('central')->transaction(function () use ($tenant, $driver, $name, $isDefault, $grantAccessTo, $initialize, $seed, &$database): TenantDatabase {
                $lockedTenant = Tenant::query()
                    ->whereKey($tenant->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->limits->assertCanProvision($lockedTenant);

                // Provisioned without the default flag, then promoted through the
                // aggregate: the "one default per tenant" rule lives in exactly one
                // place instead of being re-implemented here.
                $database = $this->provisioner->handle(
                    $lockedTenant,
                    DatabaseType::OPERATIONAL,
                    $driver,
                    isDefault: false,
                    name: $name,
                    seed: $seed,
                    initialize: $initialize,
                );

                $this->limits->assertUsageWithinLimits($lockedTenant);

                if ($isDefault) {
                    $lockedTenant->promoteDefaultOperationalDatabase($database);
                }

                if ($grantAccessTo !== null) {
                    $this->grantAccess($grantAccessTo, $database);
                }

                return $database;
            });
        } catch (Throwable $exception) {
            if ($exception instanceof \App\Exceptions\IncompleteDatabaseException) {
                $failed = $exception->database;
                $failed->exists = false;
                $failed->save();
            }
            if ($database !== null) {
                try {
                    $this->provisioner->discard($database);
                } catch (Throwable $cleanup) {
                    $database->status = \App\Enums\DatabaseStatus::FAILED;
                    $database->is_default = false;
                    $database->exists = false;
                    $database->save();
                    report($cleanup);
                }
            }
            throw $exception;
        } finally {
            DB::purge('operational');
            config(['database.connections.operational' => $previousConnection]);
        }
    }

    private function grantAccess(PrimaryUser $user, TenantDatabase $database): void
    {
        UserDatabaseAccess::firstOrCreate([
            'user_id' => $user->id,
            'tenant_database_id' => $database->id,
        ]);
    }

    /**
     * Verify the granting user lives in this tenant's primary database.
     *
     * Primary User rows carry no `tenant_id` column (tenancy *is* the `primary`
     * connection), so membership can only be verified by re-reading the user
     * from the tenant's own primary database.
     */
    private function assertUserBelongsToTenant(Tenant $tenant, PrimaryUser $user): void
    {
        $primary = $tenant->primaryDatabase();

        if ($primary === null || $primary->status->value !== 'active') {
            throw new TenantException(
                'Tenant ['.$tenant->id.'] has no active primary database.',
            );
        }

        if (! PrimaryUser::query()->whereKey($user->id)->exists()) {
            throw new RuntimeException(
                'User ['.$user->id.'] does not belong to tenant ['.$tenant->id.'].',
            );
        }
    }
}
