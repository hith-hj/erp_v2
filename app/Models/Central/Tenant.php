<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Central tenant registry (Spec §5).
 *
 * `plan` is the ULID of the tenant's current plan (FK → plans.id). Because the
 * column name shadows the `plan()` relation on attribute reads, always resolve
 * the related Plan through the relation builder (`$tenant->plan()->first()`),
 * never through `$tenant->plan` (which returns the raw ULID string).
 */
final class Tenant extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'name',
        'status',
        'plan',
    ];

    protected $attributes = [
        'status' => 'provisioning',
    ];

    protected $casts = [
        'status' => TenantStatus::class,
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', TenantStatus::ACTIVE);
    }

    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::ACTIVE;
    }

    public function isProvisioning(): bool
    {
        return $this->status === TenantStatus::PROVISIONING;
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::SUSPENDED;
    }

    public function isFailed(): bool
    {
        return $this->status === TenantStatus::FAILED;
    }

    public function isDeleting(): bool
    {
        return $this->status === TenantStatus::DELETING;
    }

    public function isDeleted(): bool
    {
        return $this->status === TenantStatus::DELETED;
    }

    /**
     * Whether the tenant is in a state that permits authentication.
     * Currently only `active` tenants may authenticate.
     */
    public function canAuthenticate(): bool
    {
        return in_array($this->status, TenantStatus::authenticatable(), true);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan', 'id');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class, 'tenant_id', 'id');
    }

    public function databases(): HasMany
    {
        return $this->hasMany(TenantDatabase::class, 'tenant_id', 'id');
    }

    /**
     * The tenant's primary database (type = 'primary').
     */
    public function primaryDatabase(): ?TenantDatabase
    {
        return $this->databases()
            ->where('type', DatabaseType::PRIMARY)
            ->first();
    }

    /**
     * The tenant's operational databases (type = 'operational').
     */
    public function operationalDatabases(): HasMany
    {
        return $this->databases()
            ->where('type', DatabaseType::OPERATIONAL);
    }

    /**
     * Active operational databases for this tenant.
     */
    public function activeOperationalDatabases(): HasMany
    {
        return $this->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE);
    }
}
