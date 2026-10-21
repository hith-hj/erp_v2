<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Auth\SessionAuthenticator;
use App\Services\Tenancy\TenantHandoff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Redeem a central-to-tenant handoff and sign the visitor in (Step 14.1 /
 * Spec §17).
 *
 * This route sits on the **tenant** host and is deliberately *not* behind
 * `auth:tenant` — the handoff is what authenticates the visitor. Everything
 * else about it is enforced by the normal tenant chain
 * (`tenant-host` → `tenant-identify` → `tenant-primary-database`), so a token
 * can only ever sign someone into the tenant whose host they are on.
 *
 * Two refusals are audited rather than merely returned, because a rejected
 * handoff on a tenant host is worth knowing about: an unknown, expired,
 * already-used or foreign token, and a tenant with no administrator to sign in
 * as. Neither is distinguishable to the caller, so the log is the only place
 * the reason survives.
 */
final class AcceptTenantHandoff
{
    public function __construct(
        private SessionAuthenticator $authenticator,
        private TenantHandoff $handoff,
    ) {}

    /**
     * The tenant user to sign in as: this tenant's first `admin` role holder.
     *
     * The lookup runs on the already-initialised `primary` connection, so it
     * is inherently tenant-scoped — a different tenant's admin can never be
     * selected here.
     *
     * @throws TenantException when the token is unusable or there is no admin
     */
    public function handle(Tenant $tenant, Request $request): PrimaryUser
    {
        $token = $request->input('token');

        // Not validated as form input: a handoff arrives by link, so a malformed
        // URL should land the visitor on the login screen with a readable
        // message rather than on a generic validation error page.
        if (! is_string($token) || $token === '') {
            throw $this->rejected($tenant, $request, 'This sign-in link is incomplete.');
        }

        $issued = $this->handoff->redeem($tenant, $token);

        if ($issued === null) {
            throw $this->rejected(
                $tenant,
                $request,
                'This sign-in link is invalid, expired or has already been used.'
            );
        }

        $user = $this->resolveImpersonatee();

        if ($user === null) {
            throw $this->rejected($tenant, $request, 'No tenant administrator is available to sign in as.');
        }

        // Phase 14 never mutates TenantContext from the central request; the
        // tenant is resolved again here by the normal host-based flow.
        $this->authenticator->loginAs($user, $request, 'tenant');

        Log::info('Accepted tenant handoff', [
            'tenant' => (string) $tenant->id,
            'handoff' => (string) $issued->id,
            'central_user' => $issued->central_user_id,
            'tenant_user' => (string) $user->id,
        ]);

        return $user;
    }

    /**
     * Record a refusal and turn it into the exception the caller reports.
     */
    private function rejected(Tenant $tenant, Request $request, string $message): TenantException
    {
        Log::warning('Rejected tenant handoff', [
            'tenant' => (string) $tenant->id,
            'ip' => $request->ip(),
            'reason' => $message,
        ]);

        return new TenantException($message);
    }

    private function resolveImpersonatee(): ?PrimaryUser
    {
        return PrimaryUser::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', 'admin'))
            ->orderBy('id')
            ->first();
    }
}
