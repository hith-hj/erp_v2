<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\Auth\SessionAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Central admin authentication (Step 11.3 / Spec §14).
 *
 * Central users live in the central registry (`central_users`) and are
 * authenticated with the `central` guard. A tenant user can never satisfy this
 * guard, and a central user can never satisfy the `tenant` guard.
 */
final class AuthController extends Controller
{
    public function __construct(private SessionAuthenticator $authenticator) {}

    public function showLoginForm(): View
    {
        return view('central.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $this->authenticator->login($request, 'central');

        return redirect()->intended(route('central.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->authenticator->logout($request, 'central');

        return redirect()->route('central.login');
    }
}
