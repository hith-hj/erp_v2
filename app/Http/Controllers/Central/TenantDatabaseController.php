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
 * Central operational-database management for a tenant (Step 11.3 / Spec §13).
 *
 * Adding a database is delegated to {@see AddOperationalDatabase}, which
 * enforces the plan count/size caps *before* anything is created.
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

    public function store(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            'driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            'name' => ['nullable', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            $database = app(AddOperationalDatabase::class)->handle(
                $tenant,
                $validated['driver'] ?? DatabaseDriver::SQLITE->value,
                $validated['name'] ?? null,
                (bool) ($validated['is_default'] ?? false),
            );
        } catch (PlanLimitExceededException $e) {
            // Fail closed: nothing was created (Spec §35).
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
