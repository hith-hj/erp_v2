<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Databases\AddOperationalDatabase;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreTenantDatabaseRequest;
use App\Models\Central\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Central operational-database management for a tenant.
 *
 * The controller only maps a validated form onto {@see AddOperationalDatabase}
 * and translates domain failures into form errors; the plan caps, the
 * default-flag bookkeeping and the provisioning itself all live in the action.
 */
final class TenantDatabaseController extends Controller
{
    public function index(Tenant $tenant): View
    {
        $query = $tenant->databases()->with('latestMigration')->getQuery();
        $perPage = \App\Support\TableQuery::apply($query, request(), ['name'], ['name', 'type', 'driver', 'status', 'size_bytes']);

        return view('central.tenants.databases', [
            'tenant' => $tenant,
            'databases' => $query->paginate($perPage)->withQueryString(),
        ]);
    }

    public function migrate(\Illuminate\Http\Request $request, Tenant $tenant, string $database, \App\Actions\Databases\QueueOperationalDatabaseMigration $queue): RedirectResponse
    {
        $queue->handle($request->user('central'), $tenant, $database);

        return redirect()->back()->with('status', __('tenant-driver.migration_queued'));
    }

    public function store(
        StoreTenantDatabaseRequest $request,
        Tenant $tenant,
        AddOperationalDatabase $addDatabase,
    ): RedirectResponse {
        try {
            $database = $addDatabase->handle(
                $tenant,
                $request->driver(),
                $request->name(),
                $request->isDefault(),
            );
        } catch (PlanLimitExceededException $e) {
            // Fail closed: the action checked the cap before creating anything.
            throw ValidationException::withMessages(['driver' => $e->getMessage()]);
        } catch (TenantException $e) {
            report($e);

            throw ValidationException::withMessages(['driver' => $e->getMessage()]);
        }

        return redirect()
            ->route('central.tenants.databases.index', $tenant)
            ->with('status', __('Database ":name" provisioned.', ['name' => $database->name]));
    }
}
