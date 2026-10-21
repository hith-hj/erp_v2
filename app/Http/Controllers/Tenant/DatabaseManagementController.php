<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Databases\AddOperationalDatabase;
use App\Actions\Databases\UpdateDatabaseAccess;
use App\Enums\DatabaseDriver;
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
    public function index(): View
    {
        $databases = tenant()->operationalDatabases()->orderBy('name')->orderBy('id')->paginate(5, ['*'], 'databases_page')->withQueryString();

        $users = User::query()->select(['id', 'name', 'email'])->orderBy('name')->orderBy('id')
            ->paginate(25, ['*'], 'users_page')->withQueryString();

        return view('tenant.operational-databases.manage', [
            'databases' => $databases,
            'users' => $users,
            'grants' => UserDatabaseAccess::query()->whereIn('tenant_database_id', $databases->getCollection()->modelKeys())
                ->whereIn('user_id', $users->getCollection()->modelKeys())->get()->groupBy('tenant_database_id'),
        ]);
    }

    public function store(StoreOperationalDatabaseRequest $request, AddOperationalDatabase $add): RedirectResponse
    {
        try {
            $add->handle(
                tenant(),
                DatabaseDriver::from($request->validated('driver')),
                $request->validated('name'),
                $request->boolean('is_default'),
                $request->user('tenant'),
            );
        } catch (PlanLimitExceededException $exception) {
            throw ValidationException::withMessages(['driver' => $exception->getMessage()]);
        } catch (TenantException $exception) {
            report($exception);
            throw ValidationException::withMessages(['driver' => __('The database could not be provisioned.')]);
        }

        return redirect()->route('tenant.database-management.index')->with('status', __('Operational database provisioned.'));
    }

    public function updateAccess(UpdateDatabaseAccessRequest $request, string $database, UpdateDatabaseAccess $update): RedirectResponse
    {
        $model = tenant()->databases()->where('type', DatabaseType::OPERATIONAL)->whereKey($database)->firstOrFail();
        $update->handle($request->user('tenant'), $model, $request->validated('users'), $request->validated('scope'));

        return redirect()->route('tenant.database-management.index', $request->only(['users_page', 'databases_page']))
            ->with('status', __('Database access updated.'));
    }
}
