<?php

declare(strict_types=1);

namespace App\Services\ReferenceData;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use App\Services\Auth\PlanLimitHttpGuard;
use App\Services\Database\OperationalDatabaseGuard;
use App\Services\Database\TenantConnectionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ReferenceDataAccess
{
    public function authorize(User $actor, string $ability): void
    {
        $database = app(OperationalDatabaseGuard::class)->require()->fresh();
        $tenant = tenant()?->fresh();
        abort_unless($tenant !== null && $tenant->status === TenantStatus::ACTIVE && $database !== null, 403);
        abort_unless((string) $database->tenant_id === (string) $tenant->id
            && $database->type === DatabaseType::OPERATIONAL
            && $database->status === DatabaseStatus::ACTIVE
            && $this->connectionMatches($database, 'operational'), 403);
        $primary = $tenant->databases()->where('type', DatabaseType::PRIMARY)->where('status', DatabaseStatus::ACTIVE)->first();
        abort_unless($primary !== null
            && $this->connectionMatches($primary, 'primary'), 403);
        $currentActor = User::query()->whereKey($actor->id)->where('is_active', true)->first();
        abort_unless($actor->is_active && ! $actor->trashed() && $currentActor !== null, 403);
        Gate::forUser($currentActor)->authorize($ability);
        abort_unless($currentActor->canAccessDatabase($database), 403);
        app(PlanLimitHttpGuard::class)->assertWithinPlanLimits($tenant);
        if (! str_ends_with($ability, '.view')) {
            abort_unless(app(\App\Services\Plans\PlanResolver::class)->requireSubscription($tenant)->allowsWrite(), 403);
        }
    }

    private function connectionMatches(TenantDatabase $database, string $name): bool
    {
        $expected = app(TenantConnectionFactory::class)->make($database);
        $actual = DB::connection($name);
        foreach (['driver', 'database', 'host', 'port', 'username'] as $key) {
            if (array_key_exists($key, $expected) && (string) $expected[$key] !== (string) $actual->getConfig($key)) {
                return false;
            }
        }

        return true;
    }
}
