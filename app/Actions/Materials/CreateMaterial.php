<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\OperationalDatabaseGuard;

/**
 * Create an operational material (Spec §25).
 *
 * The `operational` connection already points at the database this user
 * selected, but the guard is re-asserted anyway: the middleware deliberately
 * passes a tenant with *no* operational database through, so without it this
 * write would land on the `''` placeholder connection instead of failing.
 */
final class CreateMaterial
{
    public function __construct(private OperationalDatabaseGuard $databases) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes, ?PrimaryUser $author = null): Material
    {
        $this->databases->require();

        return Material::create([
            ...$attributes,
            // Logical reference to primary.users.id — the authenticated tenant
            // user who created the row (no cross-database FK is possible).
            'created_by_user_id' => $author?->getAuthIdentifier(),
        ]);
    }
}
