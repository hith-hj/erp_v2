<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use App\Services\Auth\PlanLimitHttpGuard;
use App\Services\Database\OperationalDatabaseGuard;
use App\Services\Database\TenantConnectionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class OperationalAccess
{
    public function authorize(User $actor, string $ability): void
    {
        [$tenant, $database, $currentActor] = $this->currentWorkspace($actor);
        Gate::forUser($currentActor)->authorize($ability);
        $this->assertWorkspaceAccess($tenant, $database, $currentActor);

        if (! str_ends_with($ability, '.view')) {
            abort_unless(app(\App\Services\Plans\PlanResolver::class)->requireSubscription($tenant)->allowsWrite(), 403);
        }
    }

    /** @return list<string> The permitted view abilities for this operation. */
    public function authorizeAnyView(User $actor, string ...$abilities): array
    {
        [$tenant, $database, $currentActor] = $this->currentWorkspace($actor);
        $gate = Gate::forUser($currentActor);
        $allowed = array_values(array_filter($abilities, fn (string $ability): bool => str_ends_with($ability, '.view') && $gate->allows($ability)));
        abort_if($allowed === [], 403);
        $this->assertWorkspaceAccess($tenant, $database, $currentActor);

        return $allowed;
    }

    /** @return array{Tenant, TenantDatabase, User} */
    private function currentWorkspace(User $actor): array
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

        return [$tenant, $database, $currentActor];
    }

    private function assertWorkspaceAccess(Tenant $tenant, TenantDatabase $database, User $actor): void
    {
        abort_unless($actor->canAccessDatabase($database), 403);
        app(PlanLimitHttpGuard::class)->assertWithinPlanLimits($tenant);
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
