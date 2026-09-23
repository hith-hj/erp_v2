<?php

declare(strict_types=1);

namespace Database\Seeders\Primary;

use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class RbacSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Roles seeded into every tenant primary database (Step 8.3 / Spec §15).
     *
     * @var array<int, string>
     */
    public const ROLES = ['admin', 'manager', 'user'];

    /**
     * Permissions seeded into every tenant primary database. Wildcards are
     * granted per role and expanded by User::hasPermission().
     *
     * @var array<int, string>
     */
    public const PERMISSIONS = ['users.*', 'databases.*'];

    /**
     * Permission grants per role. `admin` receives every permission; `manager`
     * may administer operational database access; `user` has no grants and only
     * acts through explicit `user_database_access` rows.
     *
     * @var array<string, array<int, string>>
     */
    public const GRANTS = [
        'admin' => ['users.*', 'databases.*'],
        'manager' => ['databases.*'],
        'user' => [],
    ];

    /**
     * All role/permission data is tenant-local: this seeder runs against the
     * tenant's primary connection (the Primary models declare it).
     */
    public function run(): void
    {
        $roles = [];
        foreach (self::ROLES as $name) {
            $roles[$name] = Role::firstOrCreate(['name' => $name]);
        }

        $permissions = [];
        foreach (self::PERMISSIONS as $name) {
            $permissions[$name] = Permission::firstOrCreate(['name' => $name]);
        }

        foreach (self::GRANTS as $role => $names) {
            $ids = array_map(
                static fn (string $name): string => (string) $permissions[$name]->id,
                $names
            );

            $roles[$role]->permissions()->syncWithoutDetaching($ids);
        }
    }
}
