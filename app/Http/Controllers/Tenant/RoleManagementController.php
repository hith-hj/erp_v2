<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\SaveRoleRequest;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class RoleManagementController extends Controller
{
    public function index(): View
    {
        $query = Role::with('permissions')->withCount('users');
        $perPage = \App\Support\TableQuery::apply($query, request(), ['name'], ['name']);

        return view('tenant.roles.index', ['roles' => $query->paginate($perPage)->withQueryString()]);
    }

    public function create(): View
    {
        return $this->form(new Role);
    }

    public function edit(string $role): View
    {
        return $this->form(Role::with('permissions')->findOrFail($role));
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(SaveRoleRequest $request, string $role): RedirectResponse
    {
        return $this->save($request, $role);
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        DB::connection('primary')->transaction(function () use ($request, $role): void {
            Role::where('name', 'admin')->lockForUpdate()->firstOrFail();
            $target = Role::lockForUpdate()->findOrFail($role);
            $this->assertEditable($target);
            if ($target->users()->exists()) {
                throw ValidationException::withMessages(['role' => __('Remove this role from its users before deleting it.')]);
            }
            $before = $this->snapshot($target);
            $target->delete();
            $this->audit($request, $target, 'role.deleted', $before, null);
        });

        return redirect()->route('tenant.roles.index')->with('status', __('Role deleted.'));
    }

    private function save(SaveRoleRequest $request, ?string $id): RedirectResponse
    {
        DB::connection('primary')->transaction(function () use ($request, $id): void {
            Role::where('name', 'admin')->lockForUpdate()->firstOrFail();
            $target = $id ? Role::lockForUpdate()->findOrFail($id) : new Role;
            $this->assertEditable($target);
            $before = $target->exists ? $this->snapshot($target) : null;
            $permissions = Permission::whereIn('name', Permission::NAMES)->get();
            $holder = new User;
            $holder->setRelation('roles', (new Role)->newCollection());
            $holder->setRelation('permissions', $permissions->whereIn('id', $request->validated('permissions')));
            $abilities = $permissions->reject(fn (Permission $permission): bool => str_ends_with($permission->name, '.*'));
            if ($permissions->isNotEmpty() && ($abilities->isEmpty() ? $permissions : $abilities)->every(fn (Permission $permission): bool => $holder->hasPermission($permission->name))) {
                throw ValidationException::withMessages(['permissions' => __('Only the administrator role may have all permissions.')]);
            }
            $target->fill(['name' => $request->validated('name')])->save();
            $target->permissions()->sync($request->validated('permissions'));
            $this->audit($request, $target, $id ? 'role.updated' : 'role.created', $before, $this->snapshot($target));
        });

        return redirect()->route('tenant.roles.index')->with('status', __('Role saved.'));
    }

    private function assertEditable(Role $role): void
    {
        if ($role->name === 'admin') {
            throw ValidationException::withMessages(['role' => __('The administrator role is protected.')]);
        }
    }

    private function form(Role $role): View
    {
        return view('tenant.roles.form', [
            'role' => $role,
            'permissionGroups' => Permission::whereIn('name', Permission::NAMES)->orderBy('name')->get()
                ->groupBy(fn (Permission $permission): string => \Illuminate\Support\Str::beforeLast($permission->name, '.')),
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(Role $role): array
    {
        return ['name' => $role->name, 'permissions' => $role->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all()];
    }

    /** @param array<string, mixed>|null $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(Request $request, Role $role, string $action, ?array $before, ?array $after): void
    {
        $entry = new ActivityLog;
        $entry->fill([
            'action_type' => $action, 'actionable_type' => $role->getMorphClass(), 'actionable_id' => $role->id,
            'actor_id' => $request->user('tenant')->id, 'old_values' => $before, 'new_values' => $after,
        ]);
        $entry->created_at = now();
        $entry->save();
    }
}
