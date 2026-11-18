<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Databases\CreateManagedOperationalDatabase;
use App\Actions\Databases\UpdateDatabaseAccess;
use App\Enums\DatabaseType;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreOperationalDatabaseRequest;
use App\Http\Requests\Tenant\UpdateDatabaseAccessRequest;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class DatabaseManagementController extends Controller
{
    public function index(\Illuminate\Http\Request $request): View
    {
        $databases = tenant()->operationalDatabases()
            ->when(! tenant_can('access-archived-data'), fn ($query) => $query->where('status', '!=', \App\Enums\DatabaseStatus::ARCHIVED))
            ->orderBy('name')->orderBy('id')->paginate(5, ['*'], 'databases_page')->withQueryString();

        $users = User::query()->select(['id', 'name', 'email'])->orderBy('name')->orderBy('id')
            ->when($request->validate(['user_search' => ['nullable', 'string', 'max:255']])['user_search'] ?? null,
                fn ($query, $search) => $query->where(fn ($nested) => $nested->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->paginate(25, ['*'], 'users_page')->withQueryString();

        return view('tenant.operational-databases.manage', [
            'databases' => $databases,
            'users' => $users,
            ...$this->accessOptions(),
            'grants' => UserDatabaseAccess::query()->whereIn('tenant_database_id', $databases->getCollection()->modelKeys())
                ->whereIn('user_id', $users->getCollection()->modelKeys())->get()->groupBy('tenant_database_id'),
        ]);
    }

    public function create(): View
    {
        return view('tenant.operational-databases.create', $this->accessOptions());
    }

    public function store(StoreOperationalDatabaseRequest $request, CreateManagedOperationalDatabase $create): RedirectResponse
    {
        try {
            $create->handle($request->user('tenant'), $request->validated());
        } catch (PlanLimitExceededException $exception) {
            throw ValidationException::withMessages(['database' => $exception->getMessage()]);
        } catch (TenantException|\App\Exceptions\IncompleteDatabaseException $exception) {
            report($exception);
            throw ValidationException::withMessages(['database' => __('The database could not be provisioned.')]);
        }

        return redirect()->route('tenant.database-management.create')->with('status', __('Operational database provisioned.'));
    }

    public function updateAccess(UpdateDatabaseAccessRequest $request, string $database, UpdateDatabaseAccess $update): RedirectResponse
    {
        $model = tenant()->databases()->where('type', DatabaseType::OPERATIONAL)->whereKey($database)->firstOrFail();
        if ($model->status === \App\Enums\DatabaseStatus::ARCHIVED) {
            \Illuminate\Support\Facades\Gate::forUser($request->user('tenant'))->authorize('access-archived-data');
        }
        if ($request->filled('grant_mode')) {
            $bulk = app(\App\Services\Database\BulkDatabaseAccess::class);
            $ids = $bulk->recipients($request->validated('grant_mode'), $request->validated('grant_users', []), $request->validated('grant_source'));
            $bulk->add($request->user('tenant'), $model, $ids);
        } else {
            $update->handle($request->user('tenant'), $model, $request->validated('users'), $request->validated('scope'));
        }

        return redirect()->route('tenant.database-management.index', $request->only(['users_page', 'databases_page']))
            ->with('status', __('Database access updated.'));
    }

    private function accessOptions(): array
    {
        $sources = tenant()->activeOperationalDatabases()->orderBy('name')->get();
        $canManageAccess = tenant_can('databases.manage-access');
        $counts = $canManageAccess ? UserDatabaseAccess::query()->whereIn('tenant_database_id', $sources->modelKeys())
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->selectRaw('tenant_database_id, COUNT(*) AS aggregate')->groupBy('tenant_database_id')->pluck('aggregate', 'tenant_database_id') : collect();
        foreach ($sources as $source) {
            $source->setAttribute('active_grant_count', (int) ($counts[$source->id] ?? 0));
        }

        return [
            'sources' => $sources,
            'activeUserCount' => $canManageAccess ? User::where('is_active', true)->count() : 0,
            'grantUsers' => $canManageAccess ? User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']) : collect(),
        ];
    }
}
