<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Exceptions\IncompleteDatabaseException;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Database\BulkDatabaseAccess;
use App\Services\Database\OperationalDatabaseCopy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** Tenant-facing creation, including data initialization and one-time grants. */
final class CreateManagedOperationalDatabase
{
    public function __construct(
        private AddOperationalDatabase $add,
        private OperationalDatabaseCopy $copy,
        private BulkDatabaseAccess $access,
        private ProvisionTenantDatabase $provisioner,
    ) {}

    public function handle(User $actor, array $input): TenantDatabase
    {
        Gate::forUser($actor)->authorize('databases.create');
        // Calls without a mode retain the existing API's seeded/include behavior.
        $mode = $input['copy_mode'] ?? (filled($input['copy_source'] ?? null) ? 'include' : 'default');
        if (in_array($mode, ['include', 'exclude'], true)) {
            Gate::forUser($actor)->authorize('databases.copy');
        }
        if ($input['is_default'] ?? false) {
            Gate::forUser($actor)->authorize('databases.select');
        }
        if (($input['grant_mode'] ?? 'creator') !== 'creator') {
            Gate::forUser($actor)->authorize('databases.manage-access');
        }
        $tables = $this->copy->selectedTables($mode, $mode === 'empty' ? [] : ($input['copy_tables'] ?? []));
        $source = in_array($mode, ['include', 'exclude'], true)
            ? $this->copy->validateSource($actor, $input['copy_source'] ?? '', $tables) : null;
        $ids = $this->access->recipients($input['grant_mode'] ?? 'creator', $input['grant_users'] ?? [], $input['grant_source'] ?? null);
        $database = null;

        try {
            // The registry is published only after grants commit. Connections have
            // independent transactions; compensate primary writes if central commit fails.
            return DB::connection('central')->transaction(function () use ($actor, $input, $source, $ids, $mode, $tables, &$database): TenantDatabase {
                return DB::connection('primary')->transaction(function () use ($actor, $input, $source, $ids, $mode, $tables, &$database): TenantDatabase {
                    return $this->add->handle(
                        tenant(), DatabaseDriver::from($input['driver']), $input['name'] ?? null,
                        (bool) ($input['is_default'] ?? false), $actor,
                        initialize: function (TenantDatabase $target) use ($actor, $source, $ids, $mode, $tables, &$database): void {
                            $database = $target;
                            if ($source !== null) {
                                $this->copy->validateSource($actor, $source->id, $tables);
                            }
                            $counts = $source && $tables !== [] ? $this->copy->copy($source, $target, $tables, $actor) : [];
                            $recipients = $this->access->recipients('selected', array_values(array_unique([...$ids, $actor->id])));
                            foreach ($recipients as $id) {
                                UserDatabaseAccess::firstOrCreate(['user_id' => $id, 'tenant_database_id' => $target->id]);
                            }
                            $this->audit($actor, $target, 'database_created', ['mode' => $mode, 'source' => $source?->id, 'tables' => $counts, 'users' => $recipients]);
                        },
                        seed: $mode === 'default',
                    );
                });
            });
        } catch (Throwable $exception) {
            $database ??= $exception instanceof IncompleteDatabaseException ? $exception->database : null;
            if ($database !== null) {
                // Grants are normally rolled back already, but a failed outer
                // central commit can occur after the primary transaction committed.
                UserDatabaseAccess::where('tenant_database_id', $database->id)->delete();
                try {
                    $this->provisioner->discard($database);
                } catch (Throwable $cleanup) {
                    report($cleanup);
                    $database->status = DatabaseStatus::FAILED;
                    $database->is_default = false;
                    if (! TenantDatabase::whereKey($database->id)->exists()) {
                        $database->exists = false;
                        $database->save();
                    }
                }
                $this->audit($actor, $database, 'database_creation_failed', ['source' => $source?->id, 'tables' => $input['copy_tables'] ?? []]);
            }
            throw $exception;
        }
    }

    private function audit(User $actor, TenantDatabase $database, string $action, array $values): void
    {
        $entry = new ActivityLog;
        $entry->fill([
            'action_type' => $action, 'actionable_type' => TenantDatabase::class,
            'actionable_id' => $database->id, 'operational_database_ulid' => $database->id,
            'actor_id' => $actor->id, 'new_values' => $values,
        ]);
        $entry->created_at = now();
        $entry->save();
    }
}
