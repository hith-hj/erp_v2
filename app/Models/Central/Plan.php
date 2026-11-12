<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\PlanLimit;
use App\Models\Concerns\HasVersion;
use App\Services\Plans\PlanResolver;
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
 * Limits and features live in `limits_json` / `features_json`, never in
 * per-limit columns, so adding a limit is a {@see PlanLimit} case rather than a
 * migration.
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
        'is_system_default',
    ];

    protected $attributes = [
        'limits_json' => '{}',
        'features_json' => '{}',
        'is_active' => true,
        'is_system_default' => false,
    ];

    protected $casts = [
        'limits_json' => 'array',
        'features_json' => 'array',
        'is_active' => 'boolean',
        'is_system_default' => 'boolean',
    ];

    /**
     * Editing a template drops every memoised effective plan.
     *
     * A template change reprices every tenant bound to it *and* every tenant
     * bound to one of its descendants, so the affected set is not knowable from
     * this row alone. Flushing the whole request-scoped memo is exact where an
     * attempt to narrow it could leave a stale entitlement behind.
     */
    protected static function booted(): void
    {
        $flush = static function (): void {
            app(PlanResolver::class)->flush();
        };

        self::saved($flush);
        self::deleted($flush);
    }

    /**
     * Every subscription ever made against this template, including ended and
     * superseded ones.
     *
     * Replaces the empty `plan_tenant` pivot this relation used to point at, and
     * the `tenants` relation that read the denormalised `plan` column. There is
     * no separate `tenants()` relation: a tenant *is* a subscription, so
     * filtering this by {@see TenantSubscription::scopeCurrent()} answers
     * "who is bound to this template now" without pretending a subscription row
     * is a tenant.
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
     * {@see PlanResolver} layers the parent chain, the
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
        if (! \App\Services\Plans\FeatureRegistry::has($featureKey)) {
            return false;
        }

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
     * Every feature key this template resolves to, including inherited ones.
     *
     * The nearest declaration wins, so a child that denies a feature its parent
     * grants is honoured, while a child that stays silent inherits it.
     *
     * @return array<string, bool>
     */
    public function grantsAll(): array
    {
        $features = [];

        foreach ($this->features() as $key => $definition) {
            $features[$key] = (bool) ($definition['enabled'] ?? false);
        }

        // Ancestors are applied root-first and never overwrite a key that a
        // nearer template already decided, in either direction.
        foreach (array_reverse($this->inheritanceChain()) as $ancestor) {
            foreach ($ancestor->features() as $key => $definition) {
                if (! array_key_exists($key, $features)) {
                    $features[$key] = (bool) ($definition['enabled'] ?? false);
                }
            }
        }

        return array_intersect_key($features, \App\Services\Plans\FeatureRegistry::definitions());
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
    public function limit(PlanLimit|string $key, int|float|null $default = null): int|float|null
    {
        $key = $key instanceof PlanLimit ? $key->value : $key;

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
