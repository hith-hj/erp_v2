<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\DTO\CreateTenantDTO;
use App\Exceptions\TenantException;
use App\Models\Primary\Role;
use App\Models\Primary\User as PrimaryUser;

/**
 * Create the tenant's initial super-admin in its primary database.
 *
 * Extracted from the provisioning pipeline, which previously inlined user
 * creation, role assignment and access granting as three private methods.
 *
 * Runs against the tenant's `primary` connection, so the caller must have
 * already provisioned and bound that database.
 */
final class CreateTenantAdmin
{
    /**
     * @throws TenantException when the supplied credentials are invalid
     */
    public function handle(CreateTenantDTO $dto): PrimaryUser
    {
        $errors = $dto->errors();

        if (isset($errors['adminPassword']) || isset($errors['adminEmail'])) {
            throw new TenantException(
                'Invalid tenant admin credentials: '.implode(', ', $errors)
            );
        }

        $admin = PrimaryUser::create([
            'name' => 'Tenant Admin',
            'email' => $dto->adminEmail,
            'password' => $dto->adminPassword,
        ]);

        $this->assignAdminRole($admin);

        return $admin;
    }

    /**
     * The `admin` role is seeded by the primary migrations; `firstOrCreate`
     * keeps this working against a database that was migrated but not seeded.
     */
    private function assignAdminRole(PrimaryUser $admin): void
    {
        $adminRole = Role::where('name', 'admin')->firstOrCreate([
            'name' => 'admin',
        ]);

        $admin->roles()->attach($adminRole);
    }
}
