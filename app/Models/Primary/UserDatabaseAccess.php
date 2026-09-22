<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class UserDatabaseAccess extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'primary';

    protected $table = 'user_database_access';

    protected $fillable = [
        'user_id',
        'tenant_database_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // Logical reference to central TenantDatabase — no physical FK possible
    // across database connections.
}
