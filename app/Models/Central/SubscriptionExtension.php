<?php

declare(strict_types=1);

namespace App\Models\Central;

use App\Enums\ExtensionKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something added on top of a live subscription without rebinding the tenant
 * to a different plan: extra time, an extra feature, or a one-off adjustment to
 * a single limit.
 *
 * This is what removes the old trade-off where getting one more month or one
 * more feature forced the tenant onto a different plan row.
 */
final class SubscriptionExtension extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'subscription_id',
        'kind',
        'feature_key',
        'limit_key',
        'limit_delta',
        'extra_days',
        'starts_at',
        'ends_at',
        'reason',
        'created_by',
    ];

    protected $attributes = [
        'extra_days' => 0,
    ];

    protected $casts = [
        'kind' => ExtensionKind::class,
        'limit_delta' => 'integer',
        'extra_days' => 'integer',
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'subscription_id');
    }

    public function scopeOfKind(Builder $query, ExtensionKind $kind): Builder
    {
        return $query->where('kind', $kind->value);
    }

    /**
     * Extensions in force at a given moment.
     *
     * A `NULL` `ends_at` is a permanent grant, so it is explicitly included
     * rather than filtered out by a `whereNotNull`.
     */
    public function scopeActiveAt(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now ??= \Illuminate\Support\Carbon::now()->toImmutable();

        return $query
            ->where('starts_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            });
    }

    public function isActiveAt(?CarbonInterface $now = null): bool
    {
        $now ??= \Illuminate\Support\Carbon::now()->toImmutable();

        if ($this->starts_at->isFuture($now)) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->isFuture($now);
    }

    /**
     * Whether this extension grants its feature.
     *
     * A `FEATURE` extension always grants; revoking is expressed as a feature
     * *override* on the subscription, which is a different mechanism and stays
     * separate so a temporary grant and a permanent opt-out are never confused
     * for one another.
     */
    public function grantsFeature(): bool
    {
        return $this->kind === ExtensionKind::FEATURE && $this->feature_key !== null;
    }
}
