<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Databases\AddOperationalDatabase;
use App\Enums\DatabaseDriver;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Central operational-database management for a tenant.
 *
 * The controller only maps request data onto {@see AddOperationalDatabase} and
 * translates domain failures into form errors; the plan caps, the
 * default-flag bookkeeping and the provisioning itself all live in the action.
 */
final class TenantDatabaseController extends Controller
{
    public function index(string $tenant): View
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        return view('central.tenants.databases', [
            'tenant' => $tenant,
            'databases' => $tenant->databases()->orderBy('type')->orderBy('created_at')->get(),
        ]);
    }

    public function store(Request $request, string $tenant, AddOperationalDatabase $addDatabase): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            'driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            'name' => ['nullable', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            $database = $addDatabase->handle(
                $tenant,
                // `Rule::enum` validates the value but the validator still hands
                // back the raw string, so it has to be converted explicitly.
                isset($validated['driver'])
                    ? DatabaseDriver::from($validated['driver'])
                    : DatabaseDriver::SQLITE,
                $validated['name'] ?? null,
                (bool) ($validated['is_default'] ?? false),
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
            ->with('status', 'Database "'.$database->name.'" provisioned.');
    }
}
