<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TenantDatabase extends Model
{
    use HasFactory;
    use HasUlids;

    /**
     * This model always lives in the central registry database. The actual
     * connection it describes (primary/operational) is configured at runtime
     * by the database managers (Phase 4).
     */
    protected $connection = 'central';

    protected $fillable = [
        'tenant_id',
        'name',
        'type',
        'driver',
        'host',
        'port',
        'database',
        'username',
        'password',
        'connection_options',
        'path',
        'status',
        'is_default',
        'size_bytes',
    ];

    protected $attributes = [
        'type' => 'operational',
        'driver' => 'sqlite',
        'status' => 'provisioning',
        'is_default' => false,
        'size_bytes' => 0,
    ];

    protected $casts = [
        'password' => 'encrypted',
        'connection_options' => 'encrypted:array',
        'type' => DatabaseType::class,
        'driver' => DatabaseDriver::class,
        'status' => DatabaseStatus::class,
        'is_default' => 'boolean',
        'size_bytes' => 'integer',
    ];

    public function latestMigration(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OperationalDatabaseMigration::class, 'tenant_database_id')->latestOfMany('id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }

    /**
     * The raw (encrypted) password as stored, without decrypting.
     */
    public function getRawPassword(): ?string
    {
        return $this->getAttributes()['password'] ?? null;
    }
}
