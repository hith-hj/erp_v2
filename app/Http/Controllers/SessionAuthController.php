<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Services\Auth\SessionAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Shared sign-in / sign-out behaviour for the two guarded contexts.
 *
 * The central and tenant login screens differ only in which guard they
 * authenticate against, which login view they render, and where they send the
 * visitor afterwards. That difference is data, not logic, so it is expressed
 * as two abstract members here and the flow itself is written once.
 *
 * This also makes the security-critical part — bind the tenant connection,
 * verify credentials, regenerate the session id — exist in exactly one place.
 */
abstract class SessionAuthController extends Controller
{
    public function __construct(protected SessionAuthenticator $authenticator) {}

    /**
     * The guard this context authenticates with (`central` or `tenant`).
     */
    abstract protected function guard(): string;

    /**
     * The login screen for this context.
     */
    abstract protected function loginView(): string;

    /**
     * The named route to send a freshly authenticated visitor to.
     */
    abstract protected function dashboardRoute(): string;

    /**
     * The named login route for this context.
     */
    abstract protected function loginRoute(): string;

    final public function showLoginForm(): View
    {
        return view($this->loginView());
    }

    final public function login(LoginRequest $request): RedirectResponse
    {
        $this->authenticator->login($request, $this->guard(), $request->credentials());

        return redirect()->intended(route($this->dashboardRoute()));
    }

    final public function logout(): RedirectResponse
    {
        $this->authenticator->logout($this->guard());

        return redirect()->route($this->loginRoute());
    }
}
