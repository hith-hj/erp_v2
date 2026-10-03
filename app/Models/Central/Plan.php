<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\PlanLimit;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plan *template* in the central catalogue (Spec §5, §28).
 *
 * A template is not a tenant's plan. It is the shape a tenant is bound to by a
 * {@see TenantSubscription}, which may narrow it (per-tenant overrides), widen
 * it (extensions), or outlive it entirely (time). Everything a template
 * declares is therefore a default, never a guarantee about a specific tenant.
 *
 * Two mechanisms make the catalogue forkable, which is what "template" buys:
 *
 *  - `slug` is unique while `name` is not, so a template can be cloned
 *    per-tenant (`enterprise-acme`) without renaming the original.
 *  - `parent_id` chains templates, so a regional or tiered variant inherits
 *    rather than restating its parent's limits and features.
 *
 * `max_operational_databases` / `max_database_size_mb` /
 * `max_total_database_size_mb` are superseded by `limits_json` and are kept
 * readable until {@see \App\Services\Database\PlanLimitGuard} is switched over
 * to the resolver. New writes go to `limits_json` only.
 */
final class Plan extends Model
{
    use HasFactory;
    use HasUlids;
    use HasVersion;

    protected $connection = 'central';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'parent_id',
        'limits_json',
        'features_json',
        'is_active',
        'max_operational_databases',
        'max_database_size_mb',
        'max_total_database_size_mb',
        'is_system_default',
    ];

    protected $attributes = [
        'limits_json' => '{}',
        'features_json' => '{}',
        'is_active' => true,
        'max_operational_databases' => 0,
        'max_database_size_mb' => 0,
        'max_total_database_size_mb' => 0,
        'is_system_default' => false,
    ];

    protected $casts = [
        'limits_json' => 'array',
        'features_json' => 'array',
        'is_active' => 'boolean',
        'is_system_default' => 'boolean',
        'max_operational_databases' => 'integer',
        'max_database_size_mb' => 'integer',
        'max_total_database_size_mb' => 'integer',
    ];

    /**
     * Tenants whose *current* subscription points at this template.
     *
     * Deliberately reads `tenants.plan`, the denormalised pointer, so it
     * reflects who is bound now rather than who ever was. Use
     * {@see subscriptions()} for the full history.
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'plan', 'id');
    }

    /**
     * Every subscription ever made against this template, including ended and
     * superseded ones.
     *
     * Replaces the empty `plan_tenant` pivot this relation used to point at.
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'plan_id', 'id');
    }

    /**
     * The template this one inherits from, if any.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Templates that inherit from this one.
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * System-default plan (the one seeded for fresh installs).
     */
    public function scopeSystemDefault(Builder $query): Builder
    {
        return $query->where('is_system_default', true);
    }

    /**
     * This template's own declared limits, before inheritance.
     *
     * {@see \App\Services\Plans\PlanResolver} layers the parent chain, the
     * subscription overrides and the active extensions on top of these.
     *
     * @return array<string, mixed>
     */
    public function limits(): array
    {
        return $this->limits_json ?? [];
    }

    /**
     * This template's declared features, as `key => ['enabled' => bool, ...]`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function features(): array
    {
        return $this->features_json ?? [];
    }

    /**
     * Whether this template grants a feature, following inheritance.
     *
     * A child's explicit `enabled: false` wins over a parent's `true`; silence
     * is not a denial, so the question keeps walking up the chain.
     */
    public function grants(string $featureKey): bool
    {
        $own = $this->features();

        if (array_key_exists($featureKey, $own)) {
            return (bool) ($own[$featureKey]['enabled'] ?? false);
        }

        foreach ($this->inheritanceChain() as $ancestor) {
            $inherited = $ancestor->features();

            if (array_key_exists($featureKey, $inherited)) {
                return (bool) ($inherited[$featureKey]['enabled'] ?? false);
            }
        }

        return false;
    }

    /**
     * This template's ancestors, nearest first.
     *
     * Depth-capped *and* cycle-guarded, because a loop introduced by a bad
     * write would otherwise spin here for the life of the request. A truncated
     * chain means "this is the inheritance we could read", not "this template
     * has no parent".
     *
     * @return array<int, self>
     */
    public function inheritanceChain(int $maxDepth = 10): array
    {
        $chain = [];
        $seen = [$this->id => true];
        $current = $this;

        for ($depth = 0; $depth < $maxDepth; $depth++) {
            $parentId = $current->parent_id;

            if ($parentId === null || isset($seen[$parentId])) {
                break;
            }

            $parent = self::query()->find($parentId);

            if ($parent === null) {
                break;
            }

            $seen[$parentId] = true;
            $chain[] = $parent;
            $current = $parent;
        }

        return $chain;
    }

    /**
     * The effective value of one limit for this template, following
     * inheritance.
     *
     * The nearest declaration wins, so a child that overrides one key still
     * inherits every key it stays silent about.
     */
    public function limit(string $key, int|float|null $default = null): int|float|null
    {
        $own = $this->limits();

        if (array_key_exists($key, $own)) {
            return PlanLimit::coerceNumber($own[$key]);
        }

        foreach ($this->inheritanceChain() as $ancestor) {
            $inherited = $ancestor->limits();

            if (array_key_exists($key, $inherited)) {
                return PlanLimit::coerceNumber($inherited[$key]);
            }
        }

        return $default;
    }

    /**
     *  Templates that may be newly assigned to a tenant.
     *
     * A retired template keeps its subscriptions and its history; it just
     * stops appearing in the picker.
     */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
