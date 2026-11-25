<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Reads operational materials from whichever database is currently open.
 *
 * Deliberately **not** the `Material` model's scope: this query must run only
 * after the operational connection is configured, so every entry point goes
 * through {@see OperationalDatabaseGuard} first rather than trusting middleware
 * to have passed a tenant that actually has a database.
 *
 * Rows are fetched by key explicitly rather than through route-model binding —
 * `SubstituteBindings` runs in the `web` group *before* the operational
 * middleware configures the connection, so an implicit binding would query the
 * unconfigured placeholder connection.
 */
final class MaterialReader
{
    public function __construct(private OperationalDatabaseGuard $databases) {}

    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $this->databases->require();

        $query = Material::query()->when($filters['book_id'] ?? null, fn ($q, $id) => $q->whereHas('books', fn ($books) => $books->whereKey($id)))->with(['parent', 'defaultUnitMapping.defaultUnit']);
        $perPage = \App\Support\TableQuery::apply($query, new \Illuminate\Http\Request($filters), ['name', 'description'], ['name', 'created_at']);

        return $query->paginate($perPage)->withQueryString();
    }

    public function findOrFail(string $material): Material
    {
        $this->databases->require();

        return Material::query()->with(['parent', 'defaultUnitMapping.defaultUnit'])->whereKey($material)->firstOrFail();
    }

    public function tree(array $filters): array
    {
        $this->databases->require();

        $nodes = Material::query()->when($filters['book_id'] ?? null, fn ($q, $id) => $q->whereHas('books', fn ($books) => $books->whereKey($id)))->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'parent_id', 'is_active'])->keyBy('id');
        $parents = $nodes->mapWithKeys(fn (Material $node) => [
            $node->id => $nodes->has($node->parent_id ?? '') ? $node->parent_id : '',
        ]);
        $expanded = [];
        for ($branch = $filters['branch'] ?? ''; $nodes->has($branch) && ! isset($expanded[$branch]); $branch = $parents[$branch]) {
            $expanded[$branch] = true;
        }

        $branches = $nodes->groupBy(fn (Material $node) => $parents[$node->id]);
        $search = $filters['search'] ?? '';

        return compact('branches', 'expanded', 'search') + ['materialCount' => $nodes->count()];
    }

    /**
     * The open operational database, for the screens that name it.
     */
    public function operationalDatabase(): TenantDatabase
    {
        return $this->databases->require();
    }
}
