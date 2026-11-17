<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\TenantDatabase;
use App\Models\Concerns\HasRoles;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

final class User extends Authenticatable
{
    use HasFactory;
    use HasRoles;
    use HasUlids;
    use Notifiable;
    use SoftDeletes;

    protected $connection = 'primary';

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
        'is_active' => 'boolean',
    ];

    protected $attributes = ['is_active' => true];

    public function databases(): HasMany
    {
        return $this->hasMany(UserDatabaseAccess::class, 'user_id', 'id');
    }

    public function profile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Whether this user has a grant for a currently active operational database.
     * Read the registry so an older model cannot bypass a status change.
     */
    public function canAccessDatabase(TenantDatabase $db): bool
    {
        return $db->newQuery()->whereKey($db->getKey())
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->exists()
            && $this->databases()->where('tenant_database_id', $db->getKey())
                ->whereHas('user', fn ($query) => $query->where('is_active', true))->exists();
    }
}
