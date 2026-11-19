<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

trait HasRoles
{
    /**
     * Ability implication map: which abilities are satisfied by holding another
     * ability on the same resource. Keyed by the implied verb; each value lists
     * the verbs that imply it.
     *
     * `view` is implied by every write verb — acting on a record one may not
     * view is never useful, so a role that can create/update/delete/archive a
     * material may also see it. Adding a verb later is a one-line change here
     * and nowhere else.
     *
     * Implications are strictly one-directional: a `materials.view` holder
     * never satisfies `materials.create`.
     *
     * @var array<string, array<int, string>>
     */
    private const IMPLIES = [
        'view' => ['create', 'update', 'delete', 'archive', 'restore', 'copy', 'select', 'manage-access', 'change-rate', 'set-default', 'assign', 'deposit', 'receipt', 'withdrawal', 'transfer', 'reverse', 'save', 'pay', 'check', 'audit', 'return', 'refund', 'apply-credit', 'correct', 'create-recipe', 'delete-recipe', 'post', 'allocate', 'receive', 'contribute', 'withdraw', 'update-capital'],
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'role_user',
            'user_id',
            'role_id'
        );
    }

    public function hasRole(string $roleName): bool
    {
        return $this->loadMissing('roles')->roles->contains('name', $roleName);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user', 'user_id', 'permission_id');
    }

    /**
     * Whether the user holds any of the given roles.
     *
     * @param  array<int, string>  $roleNames
     */
    public function hasAnyRole(array $roleNames): bool
    {
        return $this->loadMissing('roles')->roles->whereIn('name', $roleNames)->isNotEmpty();
    }

    /**
     * Whether a role or a direct user permission grants the given ability.
     *
     * An ability is granted by any of the names {@see self::permissionNames()}
     * lists: the exact permission, every ability that implies it (see
     * {@see self::IMPLIES}), or an ancestor wildcard. So `materials.view` is held by
     * a `materials.view`, a `materials.create`, or a `materials.*` grant — while the
     * implication only runs one way.
     *
     * This is the single point every check funnels through: the Gate behind
     * each route's `can:` middleware, the side-nav's derived visibility, and
     * direct view checks. All lookups stay tenant-local: roles and permissions
     * both live in the tenant's primary database.
     */
    public function hasPermission(string $ability): bool
    {
        // Database deletion is never a tenant capability, including through wildcards.
        if ($ability === 'databases.delete') {
            return false;
        }

        return $this->loadMissing(['roles.permissions', 'permissions'])->roles
            ->flatMap(fn (Role $role) => $role->permissions)
            ->concat($this->permissions)
            ->whereIn('name', $this->permissionNames($ability))
            ->isNotEmpty();
    }

    /**
     * Every permission name that grants the given ability:
     *   * the ability itself;
     *   * every ability that implies it on the same resource (see
     *     {@see self::IMPLIES}) — `materials.view` is granted by
     *     `materials.create`, `materials.update`, `materials.archive`, …;
     *   * every ancestor wildcard — `a.b.view` is granted by `a.b.*` and `a.*`.
     *
     * A wildcard ability (`materials.*`) is exact: it is already the broadest
     * grant and needs no expansion.
     *
     * @return array<int, string>
     */
    private function permissionNames(string $ability): array
    {
        // Shared document abilities open the common routes when either kind is
        // granted. Record checks use the scoped ability; its fallback includes
        // only shared grants, never the opposite kind or another operation.
        $names = $this->basePermissionNames($ability);
        $parts = explode('.', $ability);
        if ($parts[0] === 'documents' && count($parts) === 2 && $parts[1] !== '*') {
            foreach (['sale', 'purchase'] as $kind) {
                $names = array_merge($names, $this->basePermissionNames('documents.'.$kind.'.'.$parts[1]));
            }
        } elseif ($parts[0] === 'documents' && count($parts) === 3 && in_array($parts[1], ['sale', 'purchase'], true) && $parts[2] !== '*') {
            $names = array_merge($names, $this->basePermissionNames('documents.'.$parts[2]));
        }

        return array_values(array_unique($names));
    }

    /** @return list<string> */
    private function basePermissionNames(string $ability): array
    {
        if (str_ends_with($ability, '.*')) {
            return [$ability];
        }

        $resource = str_contains($ability, '.') ? Str::beforeLast($ability, '.') : '';
        $verb = str_contains($ability, '.') ? Str::afterLast($ability, '.') : $ability;

        $names = [$ability];

        foreach (self::IMPLIES[$verb] ?? [] as $implied) {
            $names[] = $resource === '' ? $implied : $resource.'.'.$implied;
        }

        // `a.b.view` ⇒ `a.b.*`, `a.*`; a single-segment `manage-x` ⇒ `manage-x.*`.
        $prefix = $ability;
        do {
            $prefix = Str::beforeLast($prefix, '.');
            $names[] = $prefix.'.*';
        } while (str_contains($prefix, '.'));

        return array_values(array_unique($names));
    }
}
