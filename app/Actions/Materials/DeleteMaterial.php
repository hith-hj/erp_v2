<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseGuard;

/**
 * Delete an operational material.
 *
 * Operational rows soft-delete (`OperationalModel`), so an entry is reversed
 * rather than destroyed and the audit trail keeps describing it.
 */
final class DeleteMaterial
{
    public function __construct(private OperationalDatabaseGuard $databases) {}

    public function handle(string $material): void
    {
        $this->databases->require();

        Material::transactional(fn () => $this->findOrFail($material)->delete());
    }

    private function findOrFail(string $id): Material
    {
        return Material::query()->whereKey($id)->firstOrFail();
    }
}
