<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\SaveUserDatabasesRequest;
use App\Http\Requests\Tenant\SaveUserRequest;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Services\Users\TenantUserAdministration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserManagementController extends Controller
{
    public function export(\App\Http\Requests\Tenant\UserExportRequest $request, \App\Services\Reporting\UserCatalogueExport $service): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $service->download($request->user('tenant'), $request->validated());
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', 'in:active,suspended,deleted']]);
        $query = User::query()->with('roles')->withCount('databases');
        if (($filters['status'] ?? '') === 'deleted') {
            $query->onlyTrashed();
        } elseif (in_array($filters['status'] ?? '', ['active', 'suspended'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        $perPage = \App\Support\TableQuery::apply($query, $request, ['name', 'email'], ['name', 'email', 'created_at']);

        return view('tenant.users.index', ['users' => $query->paginate($perPage)->withQueryString()]);
    }

    public function create(): View
    {
        return $this->form(new User);
    }

    public function edit(string $user): View
    {
        return $this->form(User::query()->with(['roles', 'permissions'])->findOrFail($user));
    }

    public function store(SaveUserRequest $request, TenantUserAdministration $users): RedirectResponse
    {
        $user = $users->save($request->user('tenant'), null, $request->validated());

        return redirect()->route('tenant.users.show', $user)->with('status', __('User created. Assign operational databases to grant access to business data.'));
    }

    public function update(SaveUserRequest $request, string $user, TenantUserAdministration $users): RedirectResponse
    {
        $target = $users->save($request->user('tenant'), User::findOrFail($user), $request->validated());

        return redirect()->route('tenant.users.show', $target)->with('status', __('User updated.'));
    }

    public function show(Request $request, string $user): View
    {
        $target = User::withTrashed()->with(['roles.permissions', 'permissions'])->withCount('databases')->findOrFail($user);
        $filter = $request->validate(['activity' => ['nullable', 'in:all,performed,account']]);
        $logs = ActivityLog::query();
        $subject = fn ($q) => $q->where('actionable_type', $target->getMorphClass())->where('actionable_id', $target->id);
        if (($filter['activity'] ?? '') === 'performed') {
            $logs->where('actor_id', $target->id);
        } elseif (($filter['activity'] ?? '') === 'account') {
            $logs->where($subject);
        } else {
            $logs->where(fn ($q) => $q->where('actor_id', $target->id)->orWhere($subject));
        }

        $entries = $logs->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('tenant.users.show', [
            'managedUser' => $target,
            'entries' => $entries,
            'actorNames' => User::withTrashed()->whereIn('id', $entries->getCollection()->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function status(Request $request, string $user, TenantUserAdministration $users): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $target = User::findOrFail($user);
        $users->setActive($request->user('tenant'), $target, (bool) $data['is_active']);

        return redirect()->route('tenant.users.show', $target)->with('status', $data['is_active'] ? __('User activated.') : __('User suspended.'));
    }

    public function destroy(Request $request, string $user, TenantUserAdministration $users): RedirectResponse
    {
        $target = User::findOrFail($user);
        $users->delete($request->user('tenant'), $target);

        return redirect()->route('tenant.users.show', $target->id)->with('status', __('User deleted. Audit history has been preserved.'));
    }

    public function databases(string $user): View
    {
        $target = User::findOrFail($user);
        $databases = tenant()->operationalDatabases()->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();

        return view('tenant.users.databases', [
            'managedUser' => $target, 'databases' => $databases,
            'grantedIds' => $target->databases()->whereIn('tenant_database_id', $databases->getCollection()->modelKeys())->pluck('tenant_database_id')->all(),
        ]);
    }

    public function updateDatabases(SaveUserDatabasesRequest $request, string $user, TenantUserAdministration $users): RedirectResponse
    {
        $target = User::findOrFail($user);
        $users->databases($request->user('tenant'), $target, $request->validated('scope'), $request->validated('databases'));

        return redirect()->route('tenant.users.databases', ['user' => $target->id, 'page' => max(1, $request->integer('page', 1))])
            ->with('status', __('Database grants updated for this page.'));
    }

    private function form(User $user): View
    {
        return view('tenant.users.form', [
            'managedUser' => $user, 'roles' => Role::with('permissions')->orderBy('name')->get(),
            'permissions' => Permission::whereIn('name', Permission::NAMES)->orderBy('name')->get(),
        ]);
    }
}
