<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Primary\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

trait HasRoles
{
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
        return $this->roles()->where('name', $roleName)->exists();
    }

    /**
     * Whether the user holds any of the given roles.
     *
     * @param  array<int, string>  $roleNames
     */
    public function hasAnyRole(array $roleNames): bool
    {
        return $this->roles()->whereIn('name', $roleNames)->exists();
    }

    /**
     * Whether any of the user's roles grants the given ability.
     *
     * Permissions are seeded as wildcards (`users.*`, `databases.*`), so an
     * ability such as `users.view` is granted by `users.*` as well as by an
     * exact `users.view` permission. All lookups stay tenant-local: roles and
     * permissions both live in the tenant's primary database.
     */
    public function hasPermission(string $ability): bool
    {
        return $this->roles()
            ->whereHas('permissions', fn ($query) => $query->whereIn('name', $this->permissionNames($ability)))
            ->exists();
    }

    /**
     * All permission names that grant the given ability.
     *
     * @return array<int, string>
     */
    private function permissionNames(string $ability): array
    {
        $names = [$ability];

        if (! str_ends_with($ability, '.*')) {
            $prefix = str_contains($ability, '.')
                ? Str::before($ability, '.')
                : $ability;

            $names[] = $prefix.'.*';
        }

        return array_values(array_unique($names));
    }
}
