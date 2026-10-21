<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Databases\SelectOperationalDatabase;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Http\Requests\Tenant\SelectOperationalDatabaseRequest;
use App\Models\Central\Tenant;
use App\Services\Tenants\TenantContextPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Operational database listing and selection (Step 10.1 / Spec §16).
 *
 * The selected operational database is stored in the session as a **safe ULID
 * only**; credentials never touch the session. Every later request re-validates
 * the identifier through {@see RequireOperationalDatabase} before any connection
 * is made, so a tampered session value can never reach a database.
 */
final class OperationalDatabaseController extends Controller
{
    public function __construct(
        private TenantContextPresenter $presenter,
    ) {}

    /**
     * List the operational databases this tenant user is allowed to select.
     */
    public function index(Request $request): View
    {
        return view(
            'tenant.operational-databases.index',
            $this->presenter->selectableOperationalDatabases($request),
        );
    }

    /**
     * Select an operational database for the current session (Spec §16).
     *
     * Every check — tenant ownership, plan limits, explicit user grant — lives
     * in {@see SelectOperationalDatabase}, and each one fails closed.
     */
    public function select(
        SelectOperationalDatabaseRequest $request,
        SelectOperationalDatabase $select,
    ): RedirectResponse {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            abort(503, __('Tenant context has not been resolved.'));
        }

        $operationalDatabase = $select->handle(
            $tenant,
            $this->presenter->requireUser($request),
            $request->databaseId(),
        );

        // Safe identifier only (Spec §16, §27).
        $request->session()->put(RequireOperationalDatabase::SESSION_KEY, (string) $operationalDatabase->id);

        return redirect()
            ->route('tenant.operational-databases.index')
            ->with('status', __('Data source ":name" selected.', ['name' => $operationalDatabase->name]));
    }
}
