<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Auth\SessionAuthenticator;
use App\Services\Tenancy\TenantHandoff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Redeem a central-to-tenant handoff (Step 14.1 / Spec §17).
 *
 * This route sits on the **tenant** host and is deliberately *not* behind
 * `auth:tenant` — the handoff is what authenticates the visitor. Everything
 * else about it is still enforced by the normal tenant chain
 * (`tenant-host` → `tenant-identify` → `tenant-primary-database`), so a token
 * can only ever sign someone into the tenant whose host they are on.
 */
final class HandoffController extends Controller
{
    public function __construct(
        private SessionAuthenticator $authenticator,
        private TenantHandoff $handoff,
    ) {}

    public function accept(Request $request): RedirectResponse
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            abort(503, 'Tenant context has not been resolved.');
        }

        // Not validated with `$request->validate()`: a handoff arrives by link,
        // so a malformed URL should land the visitor on the login screen with a
        // readable message rather than on a generic validation error page.
        $token = $request->input('token');

        if (! is_string($token) || $token === '') {
            return $this->rejected($tenant, $request, 'This sign-in link is incomplete.');
        }

        $issued = $this->handoff->redeem($tenant, $token);

        if ($issued === null) {
            return $this->rejected($tenant, $request, 'This sign-in link is invalid, expired or has already been used.');
        }

        $user = $this->resolveImpersonatee();

        if (! $user instanceof PrimaryUser) {
            return redirect()
                ->route('tenant.login')
                ->with('error', 'No tenant administrator is available to sign in as.');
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

        return redirect()
            ->route('tenant.dashboard')
            ->with('status', 'Signed in to '.$tenant->name.' from the central console.');
    }

    /**
     * Refuse a handoff and send the visitor to the login screen.
     *
     * Rejections are audited too: a refused handoff on a tenant host is worth
     * knowing about (Spec §17).
     */
    private function rejected(Tenant $tenant, Request $request, string $message): RedirectResponse
    {
        Log::warning('Rejected tenant handoff', [
            'tenant' => (string) $tenant->id,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('tenant.login')
            ->with('error', $message);
    }

    /**
     * The tenant user to sign in as: this tenant's first `admin` role holder.
     *
     * The lookup runs on the already-initialised `primary` connection, so it
     * is inherently tenant-scoped — a different tenant's admin can never be
     * selected here.
     */
    private function resolveImpersonatee(): ?PrimaryUser
    {
        return PrimaryUser::query()
            ->whereHas('roles', fn (Builder $query) => $query->where('name', 'admin'))
            ->orderBy('id')
            ->first();
    }
}
