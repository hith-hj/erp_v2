<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\User;
use App\Services\Database\DatabaseLimitGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ChangeOperationalDatabase
{
    public function handle(User $actor, string $id, string $operation): void
    {
        abort_unless(in_array($operation, ['deactivate', 'archive', 'restore'], true), 404);
        Gate::forUser($actor)->authorize($operation === 'deactivate' ? 'databases.select' : 'databases.'.$operation);

        DB::connection('central')->transaction(function () use ($actor, $id, $operation): void {
            $tenant = Tenant::query()->whereKey(tenant()->id)->lockForUpdate()->firstOrFail();
            $database = $tenant->operationalDatabases()->whereKey($id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('view', $database);
            $before = ['status' => $database->status->value, 'is_default' => $database->is_default];

            if ($operation === 'restore') {
                abort_unless($database->status === DatabaseStatus::ARCHIVED, 409);
                abort_unless(app(\App\Services\Plans\PlanResolver::class)->requireSubscription($tenant)->allowsWrite(), 403);
                // Archived databases retain their plan slot and storage allowance.
                app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant);
                $database->status = DatabaseStatus::ACTIVE;
                $database->is_default = false;
            } elseif ($operation === 'archive') {
                abort_unless($database->status === DatabaseStatus::ACTIVE, 409);
                if ($database->is_default) {
                    throw ValidationException::withMessages(['database' => __('database-details.archive_default_blocked')]);
                }
                $database->status = DatabaseStatus::ARCHIVED;
                $database->is_default = false;
            } else {
                if (! $database->is_default) {
                    throw ValidationException::withMessages(['database' => __('database-details.not_active')]);
                }
                $database->is_default = false;
            }

            $database->save();
            $log = new ActivityLog;
            $log->fill([
                'action_type' => 'database_'.$operation, 'actionable_type' => TenantDatabase::class,
                'actionable_id' => $database->id, 'operational_database_ulid' => $database->id,
                'actor_id' => $actor->id, 'old_values' => $before,
                'new_values' => ['status' => $database->status->value, 'is_default' => $database->is_default],
            ]);
            $log->created_at = now();
            $log->save();
        });
    }
}
