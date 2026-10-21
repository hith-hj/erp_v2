<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Http\Middleware\IdentifyTenant;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Shared login/logout mechanics for the central and tenant guards.
 *
 * Both contexts differ only in *which* guard and *which* database it resolves
 * against, so the sequence — bind the connection, attempt, regenerate — is
 * defined once here. {@see \App\Http\Controllers\Tenant\HandoffController} reuses
 * {@see loginAs()} so a handoff signs a user in exactly the way a form post does.
 *
 * The credentials arrive already validated by
 * {@see \App\Http\Requests\LoginRequest}, so a malformed submit never reaches
 * the guard at all.
 */
final class SessionAuthenticator
{
    public function __construct(private TenantConnectionManager $connections) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws ValidationException when the credentials do not match
     */
    public function login(Request $request, string $guard, array $credentials): void
    {
        $this->ensureTenantConnection($request, $guard);

        if ($guard === 'tenant') {
            $credentials['is_active'] = true;
        }

        if (! Auth::guard($guard)->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();
    }

    /**
     * Sign an already-resolved user in, bypassing credential checking.
     *
     * The connection is *not* re-bound here: callers that resolved the user
     * (the handoff) are already running on the correct tenant connection.
     */
    public function loginAs(PrimaryUser $user, Request $request, string $guard): void
    {
        abort_unless($user->is_active && ! $user->trashed(), 403, 'This account is not active.');

        Auth::guard($guard)->login($user, remember: false);

        $request->session()->regenerate();
    }

    public function logout(string $guard): void
    {
        Auth::guard($guard)->logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    private function ensureTenantConnection(Request $request, string $guard): void
    {
        if ($guard !== 'tenant') {
            return;
        }

        $tenant = IdentifyTenant::tenantFrom($request);

        if ($tenant === null) {
            abort(503, __('Tenant context has not been resolved.'));
        }

        $this->connections->initializeTenant($tenant);
    }
}
