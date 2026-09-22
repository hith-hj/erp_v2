<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Plan extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'name',
        'description',
        'max_operational_databases',
        'max_database_size_mb',
        'max_total_database_size_mb',
        'is_system_default',
    ];

    protected $attributes = [
        'max_operational_databases' => 0,
        'max_database_size_mb' => 0,
        'max_total_database_size_mb' => 0,
        'is_system_default' => false,
    ];

    protected $casts = [
        'max_operational_databases' => 'integer',
        'max_database_size_mb' => 'integer',
        'max_total_database_size_mb' => 'integer',
        'is_system_default' => 'boolean',
    ];

    /**
     * Tenants currently assigned to this plan via the `tenants.plan` FK.
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'plan', 'id');
    }

    /**
     * Full assignment history (plan↔tenant pivot) with start_at/end_at used
     * to detect plan expiry and the need to repurchase.
     */
    public function tenantAssignments(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'plan_tenant', 'plan_id', 'tenant_id')
            ->withPivot(['start_at', 'end_at']);
    }

    /**
     * System-default plan (the one seeded for fresh installs).
     */
    public function scopeSystemDefault(Builder $query): Builder
    {
        return $query->where('is_system_default', true);
    }
}
