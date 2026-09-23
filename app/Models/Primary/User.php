<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\Central\TenantDatabase;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

final class User extends Authenticatable
{
    use HasFactory;
    use HasUlids;
    use Notifiable;

    protected $connection = 'primary';

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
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

    public function databases(): HasMany
    {
        return $this->hasMany(UserDatabaseAccess::class, 'user_id', 'id');
    }

    /**
     * Whether this user has explicit access to the given operational database.
     */
    public function canAccessDatabase(TenantDatabase $db): bool
    {
        return $this->databases()
            ->where('tenant_database_id', $db->id)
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
