<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Models\Central\TenantDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * The single place that turns a TenantDatabase record into a working schema.
 *
 * Every caller used to repeat the same four steps by hand — configure the
 * connection, ensure the SQLite file exists, `Artisan::call('migrate')`, then
 * seed — and every caller independently re-derived the type → connection and
 * type → migration-path mapping. All of that now happens here, driven by
 * {@see TenantConnectionFactory}.
 */
final class DatabaseMigrator
{
    public function __construct(
        private TenantConnectionFactory $factory,
        private TenantConnectionManager $connections,
        private TenantDatabaseFileManager $files,
    ) {}

    /**
     * Bring a database up to date, optionally running its type's seeders.
     *
     * Targets that are still `provisioning` are migrated through the
     * status-agnostic connection binding — a database cannot be `active`
     * before its own schema exists.
     */
    public function migrate(TenantDatabase $database, bool $seed = false): void
    {
        $this->prepare($database);

        $status = Artisan::call('migrate', [
            '--database' => $this->connection($database),
            '--path' => [$this->path($database)],
            '--force' => true,
        ]);
        if ($status !== 0) {
            throw new \App\Exceptions\TenantException('Database migration failed.');
        }

        if ($seed) {
            $this->seed($database);
        }
    }

    /**
     * Drop and rebuild the schema, optionally re-running its type's seeders.
     */
    public function refresh(TenantDatabase $database, bool $seed = false): void
    {
        $this->prepare($database);

        Artisan::call('migrate:fresh', [
            '--database' => $this->connection($database),
            '--path' => [$this->path($database)],
            '--force' => true,
        ]);

        if ($seed) {
            $this->seed($database);
        }
    }

    /**
     * Ensure the target exists and the connection points at it.
     */
    private function prepare(TenantDatabase $database): void
    {
        $tenantId = (string) $database->tenant_id;

        if ($database->driver === DatabaseDriver::SQLITE && $database->path === null) {
            $database->update([
                'path' => $this->files->ensureSqliteFile($database, $tenantId),
            ]);
        }

        $this->connections->configure($database->refresh());
    }

    private function seed(TenantDatabase $database): void
    {
        $connection = $this->connection($database);

        foreach ($this->factory->seedersFor($database->type) as $seeder) {
            Artisan::call('db:seed', [
                '--class' => $seeder,
                '--database' => $connection,
                '--force' => true,
            ]);
        }
    }

    private function connection(TenantDatabase $database): string
    {
        return $this->factory->connectionFor($database->type);
    }

    private function path(TenantDatabase $database): string
    {
        return $this->factory->migrationPathFor($database->type);
    }
}
