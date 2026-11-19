<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\DatabaseDriver;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\User;
use Illuminate\Support\Facades\DB;

final class SetOperationalDatabaseDriver
{
    public function handle(User $actor, Tenant $tenant, DatabaseDriver $driver): void
    {
        abort_unless($actor->exists && User::query()->whereKey($actor->id)->exists(), 403);
        DB::connection('central')->transaction(function () use ($tenant, $driver): void {
            $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->operationalDatabases()->where('status', \App\Enums\DatabaseStatus::MIGRATING)->exists(), 409, 'Wait for the database migration to finish.');
            abort_if(in_array($locked->status, [TenantStatus::DELETING, TenantStatus::DELETED], true), 409);
            $locked->update(['operational_database_driver' => $driver]);
        });
    }
}
