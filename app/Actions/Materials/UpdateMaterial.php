<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseGuard;

/**
 * Edit an operational material.
 *
 * Rows are looked up explicitly rather than through route-model binding:
 * `SubstituteBindings` runs as part of the `web` group *before* the operational
 * database middleware would have configured the connection, so an implicit
 * binding would query the unconfigured placeholder connection.
 */
final class UpdateMaterial
{
    public function __construct(private OperationalDatabaseGuard $databases) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(string $material, array $attributes): Material
    {
        $this->databases->require();

        return Material::transactional(function () use ($material, $attributes): Material {
            $model = $this->findOrFail($material);

            $model->update($attributes);

            return $model;
        });
    }

    private function findOrFail(string $id): Material
    {
        return Material::query()->whereKey($id)->firstOrFail();
    }
}
