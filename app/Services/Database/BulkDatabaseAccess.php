<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseStatus;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class BulkDatabaseAccess
{
    public function recipients(string $mode, array $ids = [], ?string $sourceId = null): array
    {
        $query = User::query()->where('is_active', true);
        if ($mode === 'copy') {
            $source = tenant()->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)->find($sourceId);
            if ($source === null) {
                throw ValidationException::withMessages(['grant_source' => __('Select an active source database.')]);
            }
            $query->whereHas('databases', fn ($grants) => $grants->where('tenant_database_id', $source->id));
        } elseif ($mode === 'selected') {
            $query->whereIn('id', $ids);
            if ((clone $query)->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['grant_users' => __('Select active users from this workspace.')]);
            }
        } elseif ($mode === 'creator') {
            return [];
        } elseif ($mode !== 'all') {
            throw ValidationException::withMessages(['grant_mode' => __('Select a supported access mode.')]);
        }

        return $query->pluck('id')->all();
    }

    public function add(User $actor, TenantDatabase $database, array $ids): void
    {
        Gate::forUser($actor)->authorize('updateAccess', $database);
        if ($database->fresh()->status !== DatabaseStatus::ACTIVE) {
            throw ValidationException::withMessages(['grant_mode' => __('Select an active database.')]);
        }
        DB::connection('primary')->transaction(function () use ($actor, $database, $ids): void {
            Role::where('name', 'admin')->lockForUpdate()->firstOrFail();
            $ids = $this->recipients('selected', $ids);
            foreach ($ids as $id) {
                UserDatabaseAccess::firstOrCreate(['user_id' => $id, 'tenant_database_id' => $database->id]);
            }
            $entry = new ActivityLog;
            $entry->fill([
                'action_type' => 'database_access_added', 'actionable_type' => TenantDatabase::class,
                'actionable_id' => $database->id, 'operational_database_ulid' => $database->id,
                'actor_id' => $actor->id, 'new_values' => ['users' => $ids],
            ]);
            $entry->created_at = now();
            $entry->save();
        });
    }
}
