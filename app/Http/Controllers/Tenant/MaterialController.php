<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Materials\CreateMaterial;
use App\Actions\Materials\DeleteMaterial;
use App\Actions\Materials\UpdateMaterial;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreMaterialRequest;
use App\Http\Requests\Tenant\UpdateMaterialRequest;
use App\Services\Materials\MaterialReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Operational material CRUD (Step 11.4 / Spec §25).
 *
 * Every route runs behind `require-operational-database` + `open-operational-database`,
 * so the `operational` connection already points at the database this user
 * selected. That is not enough on its own, though: when a tenant has no
 * operational database at all those middleware pass the request through (they
 * must, so non-operational screens keep working). So every action re-asserts
 * that a database is actually open — fail closed rather than query the `''`
 * placeholder connection.
 *
 * The controller itself holds no query and no validation: the reader owns the
 * reads, the actions own the writes, and the form requests own the rules.
 */
final class MaterialController extends Controller
{
    public function __construct(
        private MaterialReader $materials,
    ) {}

    public function index(): View
    {
        return view('tenant.materials.index', [
            'materials' => $this->materials->paginate(),
            'operationalDatabase' => $this->materials->operationalDatabase(),
        ]);
    }

    public function create(): View
    {
        return view('tenant.materials.create', [
            'operationalDatabase' => $this->materials->operationalDatabase(),
        ]);
    }

    public function show(string $material): View
    {
        return view('tenant.materials.show', [
            'material' => $this->materials->findOrFail($material),
            'operationalDatabase' => $this->materials->operationalDatabase(),
        ]);
    }

    public function store(StoreMaterialRequest $request, CreateMaterial $create): RedirectResponse
    {
        $create->handle(
            $request->materialAttributes(),
            $request->user('tenant'),
        );

        return redirect()
            ->route('tenant.materials.index')
            ->with('status', 'Material created.');
    }

    public function update(UpdateMaterialRequest $request, string $material, UpdateMaterial $update): RedirectResponse
    {
        $model = $update->handle($material, $request->materialAttributes());

        return redirect()
            ->route('tenant.materials.show', $model)
            ->with('status', 'Material updated.');
    }

    public function destroy(string $material, DeleteMaterial $delete): RedirectResponse
    {
        $delete->handle($material);

        return redirect()
            ->route('tenant.materials.index')
            ->with('status', 'Material deleted.');
    }
}
