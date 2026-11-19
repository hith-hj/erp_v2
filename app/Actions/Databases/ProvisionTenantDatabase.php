<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\DatabaseMigrator;
use App\Services\Database\TenantConnectionManager;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Provision one tenant database, of any type, end to end.
 *
 * This is the single primitive behind every database the system creates. It
 * consolidates the previously separate primary and operational provisioning
 * actions, which differed only in which type they hard-coded and which
 * seeders they ran — differences that
 * {@see \App\Services\Database\TenantConnectionFactory} already derives from
 * the type.
 *
 * The pipeline is identical for every type:
 *   1. write the registry row in `provisioning` state,
 *   2. create the SQLite file or isolated MySQL schema and account,
 *   3. migrate and seed the new schema,
 *   4. refresh the recorded size,
 *   5. flip the row to `active`.
 *
 * Deliberately **not** included: plan-limit checks and default-flag
 * bookkeeping. Those belong to the use case that decides *why* this database
 * is being created — {@see AddOperationalDatabase} for an extra operational database on
 * an existing tenant, {@see \App\Services\Database\TenantProvisioner} while
 * creating a whole tenant. Keeping them out is what guarantees the limit is
 * checked *before* anything is created.
 */
final class ProvisionTenantDatabase
{
    public function __construct(
        private DatabaseMigrator $migrator,
        private TenantConnectionManager $connections,
    ) {}

    public function handle(
        Tenant $tenant,
        DatabaseType $type,
        DatabaseDriver $driver = DatabaseDriver::SQLITE,
        bool $isDefault = false,
        ?string $name = null,
        bool $seed = true,
        ?Closure $initialize = null,
        bool $publish = true,
        ?Closure $created = null,
    ): TenantDatabase {
        // The tenant preference applies only when creating a new workspace.
        // Existing database registry rows retain their actual driver.
        if ($type === DatabaseType::OPERATIONAL) {
            $driver = $tenant->fresh()->operational_database_driver;
        }
        // 1. Registry row. Starts `provisioning`: an interrupted run must be
        //    visibly incomplete rather than look usable.
        $database = TenantDatabase::create([
            'tenant_id' => $tenant->id,
            'name' => $name ?? $this->defaultName($type, $isDefault),
            'type' => $type,
            'driver' => $driver,
            'is_default' => $isDefault,
            'status' => DatabaseStatus::PROVISIONING,
            'size_bytes' => 0,
        ]);

        // 2–3. Create the target and bring its schema up to date. The migrator
        //      owns the connection binding, the file creation and the seeders.
        try {
            $created?->__invoke($database);
            if ($driver === DatabaseDriver::MYSQL) {
                app(\App\Services\Database\MysqlDatabaseProvisioner::class)->create($database);
            }
            $this->migrator->migrate($database->refresh(), seed: $seed);
            $initialize?->__invoke($database->refresh());
            $this->connections->refreshSize($database);
            if ($publish) {
                $database->update(['status' => DatabaseStatus::ACTIVE]);
            }
        } catch (Throwable $exception) {
            $database->update(['status' => DatabaseStatus::FAILED]);
            try {
                $this->discard($database);
            } catch (Throwable $cleanup) {
                report($exception);
                throw new \App\Exceptions\IncompleteDatabaseException($database, $cleanup);
            }
            throw $exception;
        }

        return $database->refresh();
    }

    public function discard(TenantDatabase $database): void
    {
        $this->connections->forget($database->type);
        if ($database->driver === DatabaseDriver::MYSQL) {
            app(\App\Services\Database\MysqlDatabaseProvisioner::class)->discard($database);
        }
        if ($database->driver === DatabaseDriver::SQLITE && $database->path !== null) {
            $expected = mb_rtrim((string) config('tenancy.storage_path'), '/\\').DIRECTORY_SEPARATOR.$database->tenant_id.DIRECTORY_SEPARATOR.$database->id.'.sqlite';
            if ($database->path !== $expected) {
                throw new RuntimeException('Refusing to remove a database outside its generated path.');
            }
            foreach ([$expected, $expected.'-wal', $expected.'-shm', $expected.'-journal'] as $path) {
                if (is_file($path) && ! unlink($path)) {
                    throw new RuntimeException('Could not remove incomplete database.');
                }
            }
        }
    }

    /**
     * A readable default name. Generated names use a ULID and are never
     * derived from request input.
     */
    private function defaultName(DatabaseType $type, bool $isDefault): string
    {
        return match (true) {
            $type === DatabaseType::PRIMARY => 'primary',
            $isDefault => 'default',
            default => 'operational-'.Str::ulid(),
        };
    }
}
