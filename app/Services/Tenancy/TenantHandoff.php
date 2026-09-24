<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantHandoff as HandoffRecord;
use App\Models\Central\User as CentralUser;
use Illuminate\Support\Carbon;

/**
 * Issue and redeem the central-to-tenant handoff (Step 14.1 / Spec §17).
 *
 * The central app **never** mutates TenantContext. Instead it mints a
 * short-lived, single-use, auditable token and sends the browser to the
 * tenant's own hostname, where the ordinary tenant flow takes over
 * (`GET /handoff` → `TenantHandoff::redeem()` → `auth:tenant`).
 *
 * Security properties:
 *  - only the SHA-256 hash of a token is stored (a leaked row is useless),
 *  - single use (`consumed_at`),
 *  - short lived (`expires_at`),
 *  - scoped to one tenant (the lookup is always `tenant_id`-constrained),
 *  - audited (the row records the issuing central user and the redemption).
 */
final class TenantHandoff
{
    /**
     * How long an issued handoff URL stays valid.
     */
    public const TTL_MINUTES = 5;

    /**
     * Issue a handoff and return the plain token plus the tenant URL to visit.
     *
     * @return array{token: string, url: string, expires_at: Carbon}
     */
    public function issue(Tenant $tenant, ?CentralUser $issuer = null): array
    {
        if (! $tenant->domains()->primary()->exists()) {
            throw new TenantException('Tenant ['.$tenant->id.'] has no registered domain to hand off to.');
        }

        $token = bin2hex(random_bytes(32));

        HandoffRecord::query()->create([
            'tenant_id' => $tenant->id,
            'central_user_id' => $issuer?->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        return [
            'token' => $token,
            'url' => $this->url($tenant, $token),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ];
    }

    /**
     * Redeem a token, returning the consumed handoff or `null`.
     *
     * Unknown, foreign, already-used and expired tokens are all
     * indistinguishable to the caller — `null` for every failure mode.
     */
    public function redeem(Tenant $tenant, string $token): ?HandoffRecord
    {
        // Atomically claim the token. The nullable consumed_at condition makes
        // concurrent redemptions mutually exclusive: only one request can
        // affect the row, even if two requests read the record simultaneously.
        $claimed = HandoffRecord::query()
            ->where('tenant_id', $tenant->id)
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->update(['consumed_at' => now()]);

        if ($claimed !== 1) {
            return null;
        }

        return HandoffRecord::query()
            ->where('tenant_id', $tenant->id)
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    /**
     * The tenant-host URL a handoff must be redeemed on.
     *
     * The scheme follows `app.url` (http locally, https in production) so the
     * link never leaves the tenant's own host.
     */
    public function url(Tenant $tenant, string $token): string
    {
        $domain = $tenant->domains()->primary()->value('domain');

        if (! is_string($domain) || $domain === '') {
            throw new TenantException('Tenant ['.$tenant->id.'] has no primary domain.');
        }

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';

        return $scheme.'://'.$domain.'/handoff?token='.rawurlencode($token);
    }

    /**
     * Forget handoffs older than this many hours during pruning.
     */
    public function forgetExpired(Carbon $threshold): void
    {
        HandoffRecord::query()->where('expires_at', '<', $threshold)->delete();
    }
}
