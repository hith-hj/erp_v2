<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Databases\ChangeOperationalDatabase;
use App\Actions\Databases\SelectOperationalDatabase;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Http\Requests\Tenant\SelectOperationalDatabaseRequest;
use App\Models\Central\Tenant;
use App\Services\Database\OperationalDatabaseDetails;
use App\Services\Tenants\TenantContextPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Operational database listing and selection (Step 10.1 / Spec §16).
 *
 * Selection persists the tenant-wide default in the central registry. Sessions
 * only mirror its safe identifier; every request validates the persisted default.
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

    public function show(Request $request, string $database, OperationalDatabaseDetails $details): View
    {
        $model = tenant()->operationalDatabases()->findOrFail($database);
        Gate::forUser($request->user('tenant'))->authorize('view', $model);
        try {
            $summary = $details->summary($request->user('tenant'), $model);
        } catch (Throwable $exception) {
            report($exception);
            $summary = ['tables' => null, 'unavailable' => true];
        }

        return view('tenant.operational-databases.show', ['database' => $model, ...$summary]);
    }

    public function change(Request $request, string $database, ChangeOperationalDatabase $change): RedirectResponse
    {
        $change->handle($request->user('tenant'), $database, $request->route('databaseOperation'));
        $request->session()->forget(RequireOperationalDatabase::SESSION_KEY);

        return redirect()->route('tenant.operational-databases.show', $database)->with('status', __('database-details.updated'));
    }

    public function download(Request $request, string $database, OperationalDatabaseDetails $details): BinaryFileResponse
    {
        $model = tenant()->operationalDatabases()->findOrFail($database);
        $path = $details->snapshot($request->user('tenant'), $model);

        return response()->download($path, 'database-'.$model->id.'.sqlite', [
            'Content-Type' => 'application/vnd.sqlite3', 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Change the operational database for the workspace across all sessions.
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

        // Mirror only the safe identifier. Later requests resolve the registry.
        $request->session()->put(RequireOperationalDatabase::SESSION_KEY, (string) $operationalDatabase->id);

        return redirect()
            ->route('tenant.operational-databases.index')
            ->with('status', __('Operational database ":name" is now active for this workspace.', ['name' => $operationalDatabase->name]));
    }
}
