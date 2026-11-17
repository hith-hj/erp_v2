<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Enums\DatabaseStatus;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Tenancy\TenantSessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TenantUserAdministration
{
    public function __construct(private TenantSessionManager $sessions, private UserLimitGuard $userLimits) {}

    /** @param array<string, mixed> $data */
    public function save(User $actor, ?User $user, array $data): User
    {
        Gate::forUser($actor)->authorize('manage-users');
        $passwordChanged = filled($data['password'] ?? null);
        $created = $user === null;

        $saved = DB::connection('primary')->transaction(function () use ($actor, $user, $data, $passwordChanged): User {
            $admin = $this->lockAdministrators();
            if ($user === null) {
                $this->userLimits->assertCanCreate(tenant());
            }
            $target = $user ? User::query()->lockForUpdate()->findOrFail($user->id) : new User;
            $before = $target->exists ? $this->snapshot($target) : null;
            $roles = $data['roles'] ?? [];

            if (in_array($admin->id, $roles, true) && $admin->users()->when($target->exists, fn ($query) => $query->whereKeyNot($target->id))->exists()) {
                throw ValidationException::withMessages(['roles' => __('Only one administrator is allowed per tenant.')]);
            }

            if ($target->exists && $target->roles()->whereKey($admin->id)->exists() && ! in_array($admin->id, $roles, true)) {
                $this->assertCanRemoveAdministrator($actor, $target, $admin);
            }

            $target->fill(['name' => $data['name'], 'email' => $data['email']]);
            if ($passwordChanged) {
                $target->password = $data['password'];
                $target->remember_token = Str::random(60);
            }
            $target->save();
            $profile = array_intersect_key($data, array_flip(['phone_number', 'phone_number_secondary', 'address']));
            if ($profile !== []) {
                $target->profile()->updateOrCreate([], $profile);
            }
            $target->roles()->sync($roles);
            $target->permissions()->sync($data['permissions'] ?? []);
            $target->unsetRelations();
            $after = $this->snapshot($target);
            if ($passwordChanged) {
                $after['password_changed'] = true;
            }
            $this->audit($actor, $target, $before === null ? 'user.created' : 'user.updated', $before, $after);

            return $target;
        });

        if (! $created && $passwordChanged) {
            $this->sessions->revokeForUser(tenant(), $saved->id);
        }

        return $saved;
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        Gate::forUser($actor)->authorize('manage-users');
        DB::connection('primary')->transaction(function () use ($actor, $user, $active): void {
            $admin = $this->lockAdministrators();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $active) {
                $this->assertNotSelf($actor, $target);
                if ($target->roles()->whereKey($admin->id)->exists()) {
                    $this->assertCanRemoveAdministrator($actor, $target, $admin);
                }
            }
            $before = $this->snapshot($target);
            $target->is_active = $active;
            $target->remember_token = Str::random(60);
            $target->save();
            $this->audit($actor, $target, $active ? 'user.activated' : 'user.suspended', $before, $this->snapshot($target));
        });

        if (! $active) {
            $this->sessions->revokeForUser(tenant(), $user->id);
        }
    }

    public function delete(User $actor, User $user): void
    {
        Gate::forUser($actor)->authorize('manage-users');
        DB::connection('primary')->transaction(function () use ($actor, $user): void {
            $admin = $this->lockAdministrators();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->assertNotSelf($actor, $target);
            if ($target->roles()->whereKey($admin->id)->exists()) {
                $this->assertCanRemoveAdministrator($actor, $target, $admin);
            }
            $before = $this->snapshot($target);
            $target->roles()->detach();
            $target->permissions()->detach();
            $target->databases()->delete();
            $target->is_active = false;
            $target->remember_token = Str::random(60);
            $target->save();
            $target->delete();
            $this->audit($actor, $target, 'user.deleted', $before, null);
        });

        $this->sessions->revokeForUser(tenant(), $user->id);
    }

    /**
     * Replace grants only within the displayed page, preserving all others.
     *
     * @param  array<int, string>  $scope
     * @param  array<int, string>  $databaseIds
     */
    public function databases(User $actor, User $user, array $scope, array $databaseIds): void
    {
        Gate::forUser($actor)->authorize('manage-users');
        DB::connection('primary')->transaction(function () use ($actor, $user, $scope, $databaseIds): void {
            $this->lockAdministrators();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            if (array_diff($databaseIds, $scope) !== [] || tenant()->operationalDatabases()->whereIn('id', $scope)->count() !== count($scope)) {
                throw ValidationException::withMessages(['databases' => __('Choose databases from this tenant and page only.')]);
            }
            $before = $this->snapshot($target);
            $new = array_diff($databaseIds, $before['databases']);
            if (tenant()->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)->whereIn('id', $new)->count() !== count($new)) {
                throw ValidationException::withMessages(['databases' => __('New grants require an active operational database.')]);
            }
            $target->databases()->whereIn('tenant_database_id', $scope)->whereNotIn('tenant_database_id', $databaseIds)->delete();
            foreach ($databaseIds as $id) {
                UserDatabaseAccess::firstOrCreate(['user_id' => $target->id, 'tenant_database_id' => $id]);
            }
            $this->audit($actor, $target, 'user.database-access-updated', $before, $this->snapshot($target));
        });
    }

    private function lockAdministrators(): Role
    {
        // Serialize administrator assignments and removals for this tenant.
        return Role::query()->where('name', 'admin')->lockForUpdate()->firstOrFail();
    }

    private function assertNotSelf(User $actor, User $target): void
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages(['user' => __('You cannot suspend, delete, or demote your own account.')]);
        }
    }

    private function assertCanRemoveAdministrator(User $actor, User $target, Role $admin): void
    {
        $this->assertNotSelf($actor, $target);
        if (! User::query()->where('is_active', true)->whereKeyNot($target->id)
            ->whereHas('roles', fn ($query) => $query->whereKey($admin->id))->exists()) {
            throw ValidationException::withMessages(['user' => __('Keep at least one active administrator.')]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name, 'email' => $user->email, 'is_active' => $user->is_active,
            'profile' => $user->profile()->first()?->only(['phone_number', 'phone_number_secondary', 'address']),
            'roles' => $user->roles()->orderBy('roles.id')->pluck('roles.id')->all(),
            'permissions' => $user->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all(),
            'databases' => $user->databases()->orderBy('tenant_database_id')->distinct()->pluck('tenant_database_id')->all(),
        ];
    }

    /** @param array<string, mixed>|null $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $actor, User $target, string $action, ?array $before, ?array $after): void
    {
        $entry = new ActivityLog;
        $entry->fill([
            'action_type' => $action, 'actionable_type' => $target->getMorphClass(),
            'actionable_id' => $target->id, 'actor_id' => $actor->id,
            'old_values' => $before, 'new_values' => $after,
        ]);
        $entry->created_at = now();
        $entry->save();
    }
}
