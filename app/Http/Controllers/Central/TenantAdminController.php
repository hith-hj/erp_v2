<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\UpdateTenantAdminRequest;
use App\Models\Central\Tenant;
use App\Services\Tenants\TenantAdminManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class TenantAdminController extends Controller
{
    public function index(Tenant $tenant, TenantAdminManager $admins): View
    {
        try {
            $users = $admins->list($tenant);
        } catch (TenantException) {
            abort(503, __('The tenant primary database is unavailable.'));
        }

        return view('central.tenants.admins', ['tenant' => $tenant, 'admins' => $users]);
    }

    public function update(UpdateTenantAdminRequest $request, Tenant $tenant, string $admin, TenantAdminManager $admins): RedirectResponse
    {
        try {
            $admins->update($tenant, $admin, $request->validated(), $request->user('central'));
        } catch (TenantException) {
            abort(503, __('The tenant primary database is unavailable.'));
        }

        return redirect()->route('central.tenants.admins.index', $tenant)->with('status', __('Tenant administrator updated.'));
    }
}
