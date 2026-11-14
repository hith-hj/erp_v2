<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Permission extends Model
{
    use HasUlids;

    /** @var list<string> Permissions supported by tenant operations. */
    public const NAMES = [
        'databases.*',
        'databases.view',
        'databases.create',
        'databases.copy',
        'databases.select',
        'databases.manage-access',
        'settings.*',
        'settings.view',
        'settings.update',
        'materials.*',
        'materials.view',
        'materials.create',
        'materials.update',
        'materials.delete',
    ];

    protected $connection = 'primary';

    protected $fillable = [
        'name',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'permission_role',
            'permission_id',
            'role_id'
        );
    }
}
