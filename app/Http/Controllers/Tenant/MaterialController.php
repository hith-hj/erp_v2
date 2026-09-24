<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Operational material CRUD (Step 11.4 / Spec §25).
 *
 * Every route runs behind `tenant-data-source` + `tenant-operational-database`,
 * so the `operational` connection already points at the data source this user
 * selected — materials are therefore always read from, and written to, the
 * right database.
 *
 * Rows are looked up explicitly (`findOrFail`) instead of using route-model
 * binding: `SubstituteBindings` runs as part of the `web` group *before* the
 * data-source middleware would have configured the connection, so an implicit
 * binding would query the unconfigured placeholder connection.
 *
 * When a tenant has no operational database at all those middleware pass the
 * request through (they must, so non-operational screens keep working), so
 * every action re-asserts that a data source is actually active before it
 * touches the connection: fail closed rather than query the `''` placeholder.
 */
final class MaterialController extends Controller
{
    public function index(): View
    {
        return view('tenant.materials.index', [
            'materials' => Material::query()->orderBy('name')->paginate(15),
            'dataSource' => $this->requireDataSource(),
        ]);
    }

    public function create(): View
    {
        return view('tenant.materials.create', [
            'dataSource' => $this->requireDataSource(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireDataSource();

        $validated = $this->validated($request);

        Material::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            // Logical reference to primary.users.id — the authenticated tenant
            // user who created the row (no cross-database FK is possible).
            'created_by_user_id' => $request->user('tenant')?->getAuthIdentifier(),
        ]);

        return redirect()
            ->route('tenant.materials.index')
            ->with('status', 'Material created.');
    }

    public function show(string $material): View
    {
        $dataSource = $this->requireDataSource();

        return view('tenant.materials.show', [
            'material' => $this->findOrFail($material),
            'dataSource' => $dataSource,
        ]);
    }

    public function update(Request $request, string $material): RedirectResponse
    {
        $this->requireDataSource();

        $model = $this->findOrFail($material);

        $model->update($this->validated($request));

        return redirect()
            ->route('tenant.materials.show', $model)
            ->with('status', 'Material updated.');
    }

    public function destroy(string $material): RedirectResponse
    {
        $this->requireDataSource();

        $this->findOrFail($material)->delete();

        return redirect()
            ->route('tenant.materials.index')
            ->with('status', 'Material deleted.');
    }

    /**
     * The active operational data source, or a fail-closed 409.
     */
    private function requireDataSource(): TenantDatabase
    {
        $dataSource = dataSource();

        if (! $dataSource instanceof TenantDatabase) {
            abort(409, 'No operational data source is selected for this session.');
        }

        return $dataSource;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function findOrFail(string $id): Material
    {
        return Material::query()->whereKey($id)->firstOrFail();
    }
}
