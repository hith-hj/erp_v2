<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ChangeOwnPasswordRequest;
use App\Services\Auth\SessionAuthenticator;
use App\Services\Auth\TenantPasswordService;
use Illuminate\Http\RedirectResponse;

final class PasswordController extends Controller
{
    public function __invoke(ChangeOwnPasswordRequest $request, TenantPasswordService $service, SessionAuthenticator $auth): RedirectResponse
    {
        $service->change($request->user('tenant'), $request->validated());
        $auth->logout('tenant');

        return redirect()->route('tenant.login')->with('status', __('Password changed. Sign in with your new password.'));
    }
}
