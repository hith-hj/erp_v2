<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseGuard;

/**
 * Create an operational material (Spec §25).
 *
 * The `operational` connection already points at the database this user
 * selected. The guard also protects callers outside the operational routes.
 * RecordsCreator attributes the model to the authenticated tenant user.
 */
final class CreateMaterial
{
    public function __construct(private OperationalDatabaseGuard $databases) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): Material
    {
        $this->databases->require();

        return Material::transactional(fn () => Material::create($attributes));
    }
}
