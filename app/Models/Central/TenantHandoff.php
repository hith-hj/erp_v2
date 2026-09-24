<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Central-to-tenant handoff token (Phase 14 / Step 14.1 / Spec §17).
 *
 * An issued handoff is a single-use, short-lived credential. Only the hash of
 * the token is persisted, so the row alone is useless as a credential; the
 * plain token exists exactly once, inside the redirect URL it was issued for.
 */
final class TenantHandoff extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'tenant_id',
        'central_user_id',
        'token_hash',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'central_user_id', 'id');
    }

    public function scopeUnused(Builder $query): Builder
    {
        return $query->whereNull('consumed_at');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    /**
     * Whether this handoff may still be redeemed.
     */
    public function isRedeemable(): bool
    {
        return ! $this->isConsumed() && ! $this->isExpired();
    }
}
