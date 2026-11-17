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
     * Permissions seeded into every tenant primary database.
     *
     * Routes and policies enforce these capabilities; route abilities also
     * determine the matching side-nav visibility. Resource
     * permissions are stored per verb so a role can be narrowed to reading;
     * `User::hasPermission()` expands them, so a `materials.*` wildcard grant
     * would still cover all four (and any verb added later).
     *
     * @var array<int, string>
     */
    public const PERMISSIONS = Permission::NAMES;

    /**
     * Permission grants per role. `admin` receives every supported capability; `manager`
     * may administer the full material
     * catalogue; `user` has no grants and only acts through explicit
     * `user_database_access` rows.
     *
     * Narrower roles are ordinary data: create a role and grant it only
     * `materials.view`, and its users get the read-only side-nav entry with the
     * write actions hidden and denied.
     *
     * @var array<string, array<int, string>>
     */
    public const GRANTS = [
        'admin' => [
            'partner-finance.*',
            'users.export',
            'accounting.*', 'ledgers.*', 'budgets.*', 'material-reports.*',
            'documents.*',
            'manufacturing.*',
            'accounts.*',
            'cashiers.*',
            'cash-postings.*',
            'inventories.*',
            'stock.*',
            'currencies.*',
            'units.*',
            'partners.*',
            'partner-types.*',
            'account-types.*',
            'expenses.*',
            'databases.*',
            'settings.*',
            'materials.*',
        ],
        'manager' => [
            'materials.*',
        ],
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
