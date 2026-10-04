<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tenant's binding to a plan template: what it is bound to, for how long,
 * and how it departs from that template.
 *
 * This row — not `tenants.plan` — is the source of truth for what a tenant may
 * do. `tenants.plan` stays as a denormalised pointer to the current plan so the
 * existing `Tenant::plan()` relation, the central dashboard and the plan
 * dropdown keep resolving without a join.
 *
 * A key present in `overrides_json` replaces the template's value; a key absent
 * from it is inherited. That asymmetry is what lets one template serve a
 * hundred tenants with a dozen different shapes of override, and it is the
 * reason this table exists instead of more columns on `plans`.
 */
final class TenantSubscription extends Model
{
    use HasFactory;
    use HasUlids;

    protected $table = 'tenant_subscriptions';

    protected $connection = 'central';

    protected $fillable = [
        'tenant_id',
        'plan_id',
        'supersedes_id',
        'starts_at',
        'ends_at',
        'grace_ends_at',
        'status',
        'overrides_json',
        'feature_overrides_json',
    ];

    protected $attributes = [
        'status' => SubscriptionStatus::ACTIVE,
        'overrides_json' => '{}',
        'feature_overrides_json' => '{}',
    ];

    protected $casts = [
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
        'grace_ends_at' => 'immutable_datetime',
        'status' => SubscriptionStatus::class,
        'overrides_json' => 'array',
        'feature_overrides_json' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(SubscriptionExtension::class, 'subscription_id', 'id');
    }

    /**
     * The subscription this one replaced, if any.
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /**
     * The subscription that replaced this one, if any.
     */
    public function supersededBy(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_id');
    }

    /**
     * Subscriptions that currently bind their tenant.
     *
     * `active` and `grace` both bind; `expired` does not, even though the row is
     * kept for history.
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            static fn (SubscriptionStatus $status): string => $status->value,
            SubscriptionStatus::current(),
        ));
    }

    public function scopeForTenant(Builder $query, string $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * The limits in force for this tenant: the template's, with this
     * subscription's overrides applied on top.
     *
     * A key the override blob omits is inherited; a key it contains replaces
     * the template's value. Returns `[]` when there is no plan bound, so a
     * caller rendering a limit gets nothing rather than a silent zero.
     *
     * @return array<string, int|float>
     */
    public function effectiveLimits(): array
    {
        $plan = $this->plan;

        if ($plan === null) {
            return [];
        }

        $limits = [];

        foreach (array_keys($plan->limits()) as $key) {
            $value = $plan->limit($key);

            if ($value !== null) {
                $limits[$key] = $value;
            }
        }

        foreach ($this->overrides_json ?? [] as $key => $value) {
            $limits[$key] = PlanLimit::coerceNumber($value);
        }

        return $limits;
    }

    /**
     * One effective limit, or null when neither the template nor the overrides
     * declare it.
     */
    public function limit(PlanLimit|string $key): int|float|null
    {
        return $this->effectiveLimits()[$key instanceof PlanLimit ? $key->value : $key] ?? null;
    }

    /**
     * Whether the paid term has run out.
     *
     * A `NULL` `ends_at` is perpetual and therefore never ends — which is why
     * there is no sentinel date to compare against.
     */
    public function hasEnded(?CarbonInterface $now = null): bool
    {
        if ($this->ends_at === null) {
            return false;
        }

        return $this->ends_at->isPast($now);
    }

    /**
     * Whether the term has ended but the grace window is still open.
     */
    public function isInGrace(?CarbonInterface $now = null): bool
    {
        if ($this->grace_ends_at === null || ! $this->hasEnded($now)) {
            return false;
        }

        return $this->grace_ends_at->isFuture($now);
    }

    /**
     * Whether the tenant may create anything new.
     *
     * Expired is read-only: existing data stays readable so a lapsed customer
     * can still export it, but nothing new may be provisioned.
     */
    public function allowsWrite(): bool
    {
        return $this->status === SubscriptionStatus::ACTIVE
            || $this->status === SubscriptionStatus::GRACE;
    }

    /**
     * The effective end of the term, including any live time extension.
     *
     * Extensions are additive, so the latest `ends_at` among the live `time`
     * extensions wins — and an extension with no `ends_at` of its own is
     * perpetual, which makes the whole subscription perpetual.
     */
    public function effectiveEnd(?CarbonInterface $now = null): ?CarbonInterface
    {
        $now ??= \Illuminate\Support\Carbon::now()->toImmutable();

        // The same window the dated branch below applies, so a perpetual
        // extension that has not started yet cannot make the subscription
        // perpetual early.
        $liveExtension = fn (): HasMany => $this->extensions()
            ->where('kind', ExtensionKind::TIME->value)
            ->where('starts_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            });

        if ($liveExtension()->whereNull('ends_at')->exists()) {
            return null;
        }

        $extensionEnd = $liveExtension()->whereNotNull('ends_at')->max('ends_at');

        if ($extensionEnd === null) {
            return $this->ends_at;
        }

        $extensionEnd = \Illuminate\Support\Carbon::parse($extensionEnd);

        return $this->ends_at === null || $extensionEnd->greaterThan($this->ends_at)
            ? $extensionEnd
            : $this->ends_at;
    }
}
