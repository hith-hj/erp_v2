<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Http\Middleware\IdentifyTenant;
use App\Services\Database\PrimaryDatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class SessionAuthenticator
{
    public function __construct(private PrimaryDatabaseManager $primaryDatabases) {}

    public function login(Request $request, string $guard): void
    {
        $this->ensureTenantConnection($request, $guard);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard($guard)->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();
    }

    public function logout(Request $request, string $guard): void
    {
        Auth::guard($guard)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function ensureTenantConnection(Request $request, string $guard): void
    {
        if ($guard !== 'tenant') {
            return;
        }

        $tenant = IdentifyTenant::tenantFrom($request);

        if ($tenant === null) {
            abort(503, 'Tenant context has not been resolved.');
        }

        $this->primaryDatabases->initialize($tenant);
    }
}
