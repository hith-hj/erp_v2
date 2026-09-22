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
}
