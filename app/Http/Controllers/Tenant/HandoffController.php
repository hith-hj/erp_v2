<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Tenants\AcceptTenantHandoff;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Redeem a central-to-tenant handoff (Step 14.1 / Spec §17).
 *
 * This route sits on the **tenant** host and is deliberately *not* behind
 * `auth:tenant` — the handoff is what authenticates the visitor. Everything
 * else about it is still enforced by the normal tenant chain
 * (`tenant-host` → `tenant-identify` → `tenant-primary-database`), so a token
 * can only ever sign someone into the tenant whose host they are on.
 *
 * The controller's only job is the response: a redemption either signs the
 * visitor in, or sends them to the login screen with a readable reason. It does
 * not validate the token — a handoff arrives by link, so a malformed URL must
 * read as a sentence, not as a validation error page.
 */
final class HandoffController extends Controller
{
    public function accept(Request $request, AcceptTenantHandoff $accept): RedirectResponse
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            abort(503, __('Tenant context has not been resolved.'));
        }

        try {
            $accept->handle($tenant, $request);
        } catch (TenantException $e) {
            return redirect()
                ->route('tenant.login')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('tenant.dashboard')
            ->with('status', __('Signed in to :name from the central console.', ['name' => $tenant->name]));
    }
}
