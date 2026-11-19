<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Exceptions\TenantException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Central tenant registry (Spec §5).
 *
 * A tenant has no plan of its own. Which plan it is on, for how long, and with
 * what departures from that plan all live on its current
 * {@see TenantSubscription} — resolve them through
 * {@see currentSubscription()} or {@see subscriptions()}.
 *
 * There is deliberately no `plan` column and no `plan()` relation here. The
 * pair used to coexist, and the column shadowed the relation, so `$tenant->plan`
 * returned a raw ULID string while `$tenant->plan()` returned a model. Two
 * similarly-named accessors meaning different things is a trap that pays for
 * itself many times over, so both are gone.
 */
final class Tenant extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'name',
        'operational_database_driver',
        'status',
    ];

    protected $attributes = [
        'status' => 'provisioning',
        'operational_database_driver' => 'sqlite',
    ];

    protected $casts = [
        'status' => TenantStatus::class,
        'operational_database_driver' => DatabaseDriver::class,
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

    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'tenant_id', 'id');
    }

    /**
     * The subscription that currently binds this tenant, if any.
     *
     * The single place a tenant's plan is resolved from. A tenant may
     * legitimately have none — it then fails closed on its first write rather
     * than being granted unrestricted access.
     */
    public function currentSubscription(): ?TenantSubscription
    {
        return $this->subscriptions()->current()->latest('starts_at')->first();
    }

    /**
     * The plan this tenant is currently bound to.
     *
     * A convenience over {@see currentSubscription()} for callers that only
     * need the template, not the term or the overrides.
     */
    public function currentPlan(): ?Plan
    {
        return $this->currentSubscription()?->plan;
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

    /**
     * The persisted operational database used by every workspace session.
     *
     * Scoped to *active* databases on purpose: a suspended or deleting database
     * must never be auto-selected, even if it is still flagged as the default.
     * The operational database selector resolves through here so the fallback is defined
     * in exactly one place.
     */
    public function defaultOperationalDatabase(): ?TenantDatabase
    {
        return $this->operationalDatabases()
            ->where('status', DatabaseStatus::ACTIVE)
            ->where('is_default', true)
            ->orderBy('created_at')
            ->first();
    }

    /**
     * Make one operational database the tenant's default.
     *
     * The single owner of the "at most one default per tenant" rule: every
     * path that changes which database is the default goes through here, so no
     * future caller can leave the tenant with two defaults or none.
     *
     * Callers are responsible for having already serialised concurrent writers
     * (AddOperationalDatabase holds a row lock on this tenant); the method
     * itself only expresses the rule.
     */
    public function promoteDefaultOperationalDatabase(TenantDatabase $database): void
    {
        if ($database->tenant_id !== $this->id) {
            throw new TenantException(
                'Database ['.$database->id.'] does not belong to tenant ['.$this->id.'].'
            );
        }

        if ($database->type !== DatabaseType::OPERATIONAL) {
            throw new TenantException(
                'Only an operational database can be a tenant default; ['.$database->id.'] is ['.$database->type->value.'].'
            );
        }

        $this->operationalDatabases()
            ->where('is_default', true)
            ->whereKeyNot($database->getKey())
            ->update(['is_default' => false]);

        $database->forceFill(['is_default' => true])->save();
    }
}
