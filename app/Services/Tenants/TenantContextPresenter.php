<?php

declare(strict_types=1);

namespace App\Services\Tenants;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the read model behind the tenant dashboard and the operational
 * database selector (Step 11.4, Spec §16).
 *
 * Neither screen may read the `operational` connection: the dashboard is
 * reachable when no operational database is selected, and the selector is the
 * screen a user needs precisely in order to switch *away* from one that has
 * become unavailable. So everything here is answered from the tenant's own
 * central + primary data.
 */
final class TenantContextPresenter
{
    /**
     * The tenant dashboard.
     *
     * @return array<string, mixed>
     */
    public function dashboard(Request $request): array
    {
        $tenant = tenant();
        $user = $request->user('tenant');

        // The accessible count and the selected operational database are both
        // derived from the tenant's own databases, so they are loaded in one go
        // rather than with a separate count query and a second lookup.
        $accessible = $this->accessibleOperationalDatabases(
            $tenant,
            $user instanceof PrimaryUser ? $user : null,
        );

        $tenant?->setRelation('databases', $accessible);
        $tenant?->setRelation('primaryDatabase', $tenant->primaryDatabase());

        $canManageUsers = Gate::forUser($user)->allows('manage-users');
        $teamSummary = $canManageUsers
            ? PrimaryUser::query()->selectRaw('is_active, COUNT(*) as total')->groupBy('is_active')->pluck('total', 'is_active')
            : collect();

        return [
            'tenant' => $tenant,
            'primaryDatabase' => $tenant?->getRelation('primaryDatabase'),
            'accessibleOperationalDatabaseCount' => $accessible->count(),
            'selectedOperationalDatabase' => $this->selected($accessible),
            'dashboardUser' => $user,
            'dashboardDatabases' => $accessible->take(5),
            'accessibleStorageBytes' => $accessible->sum('size_bytes'),
            'dashboardRoles' => $user instanceof PrimaryUser ? $user->roles->pluck('name') : collect(),
            'canManageUsers' => $canManageUsers,
            'activeUserCount' => (int) $teamSummary->get(1, 0),
            'suspendedUserCount' => (int) $teamSummary->get(0, 0),
        ];
    }

    /**
     * The operational database selector.
     *
     * Only *explicitly granted* (`user_database_access`) active operational
     * databases are listed: this is a selector, not a discovery tool for data
     * the user cannot open.
     *
     * @return array<string, mixed>
     */
    public function selectableOperationalDatabases(Request $request): array
    {
        $tenant = tenant();
        $user = $this->requireUser($request);
        $accessible = $this->accessibleOperationalDatabases($tenant, $user);
        $statuses = Gate::forUser($user)->allows('access-archived-data')
            ? [DatabaseStatus::ACTIVE, DatabaseStatus::ARCHIVED] : [DatabaseStatus::ACTIVE];
        $query = $tenant->operationalDatabases()->getQuery()->whereIn('status', $statuses)
            ->whereIn('id', $user->databases()->pluck('tenant_database_id'));
        $perPage = \App\Support\TableQuery::apply($query, $request, ['name'], ['name', 'driver', 'size_bytes']);

        return [
            'tenant' => $tenant,
            'operationalDatabases' => $query->paginate($perPage)->withQueryString(),
            'selectedId' => $this->selected($accessible)?->id,
        ];
    }

    /**
     * The operational databases this user may select, best candidate first.
     *
     * Grants only ever reference operational databases, but the type and status
     * filters are kept explicit so a suspended or deleted database can never
     * appear as selectable.
     * Employees receive only the active default they can actually work in;
     * database managers may choose from all their active grants.
     *
     * @return Collection<int, TenantDatabase>
     */
    public function accessibleOperationalDatabases(?Tenant $tenant, ?PrimaryUser $user): Collection
    {
        if ($tenant === null) {
            return collect();
        }

        $grantedIds = $user?->databases()->pluck('tenant_database_id')->all() ?? [];

        return $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->whereIn('id', $grantedIds)
            ->when(! Gate::forUser($user)->allows('databases.view'), fn ($query) => $query->where('is_default', true))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    /**
     * The selected operational database, resolved against the tenant's own
     * databases only.
     */
    public function selected(?Collection $accessible): ?TenantDatabase
    {
        return $accessible?->firstWhere('is_default', true);
    }

    /**
     * The authenticated tenant user.
     *
     * The route is behind `auth:tenant`, so the guard has always resolved by the
     * time a controller runs; the abort is therefore defensive only.
     */
    public function requireUser(Request $request): PrimaryUser
    {
        $user = $request->user('tenant');

        if (! $user instanceof PrimaryUser) {
            abort(401);
        }

        return $user;
    }
}
