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
    public const ROLES = [
        'admin', 'data-entry', 'cash-manager',
        'sales', 'purchases', 'warehouse-manager', 'accountant',
    ];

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
     * Job roles use explicit capabilities so new operations require a deliberate
     * grant. Sales and purchases use document-kind-specific operations. All roles still
     * require explicit operational database access.
     *
     * @var array<string, array<int, string>>
     */
    public const GRANTS = [
        'admin' => [
            'feedback.*',
            'partner-finance.*',
            'users.export',
            'accounting.*', 'ledgers.*', 'budgets.*', 'material-reports.*',
            'customer-catalogue.*',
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
        'data-entry' => [
            'feedback.create',
            'materials.view', 'materials.create', 'materials.update',
            'units.view', 'units.create', 'units.update',
            'partners.view', 'partners.create', 'partners.update', 'partner-types.view',
            'currencies.view', 'inventories.view',
            'accounts.view', 'account-types.view',
            'documents.view', 'documents.create', 'documents.update',
        ],
        'cash-manager' => [
            'feedback.create',
            'cashiers.view', 'cash-postings.view', 'cash-postings.deposit',
            'cash-postings.withdrawal', 'cash-postings.transfer',
            'currencies.view', 'partners.view',
            'partner-finance.view', 'partner-finance.receive', 'partner-finance.pay',
            'documents.view', 'documents.pay', 'ledgers.view', 'ledgers.export',
        ],
        'sales' => [
            'feedback.create',
            'documents.sale.view', 'documents.sale.create', 'documents.sale.update', 'documents.sale.save',
            'materials.view', 'units.view', 'partners.view', 'partners.create',
            'partner-types.view', 'currencies.view', 'inventories.view',
            'stock.view', 'stock.receipt', 'stock.withdrawal',
        ],
        'purchases' => [
            'feedback.create',
            'documents.purchase.view', 'documents.purchase.create', 'documents.purchase.update', 'documents.purchase.save',
            'materials.view', 'units.view', 'partners.view', 'partners.create',
            'partner-types.view', 'currencies.view', 'inventories.view',
            'stock.view', 'stock.receipt', 'stock.withdrawal',
        ],
        'warehouse-manager' => [
            'feedback.create',
            'inventories.view', 'inventories.create', 'inventories.update', 'inventories.assign',
            'stock.view', 'stock.receipt', 'stock.withdrawal', 'stock.transfer',
            'materials.view', 'units.view', 'documents.view',
        ],
        'accountant' => [
            'feedback.create',
            'accounting.view', 'accounting.allocate', 'accounting.export',
            'accounts.view', 'expenses.view', 'expenses.create', 'expenses.update',
            'account-types.view', 'currencies.view', 'cashiers.view', 'cash-postings.view',
            'partners.view', 'partner-finance.view', 'documents.view', 'documents.check', 'documents.audit',
            'ledgers.view', 'ledgers.export', 'budgets.view', 'budgets.create', 'budgets.export',
            'inventories.view', 'materials.view', 'material-reports.view', 'material-reports.export',
        ],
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
            // Replace the former shared defaults; retain other explicit custom grants.
            if (in_array($role, ['sales', 'purchases'], true)) {
                $roles[$role]->permissions()->detach(Permission::query()->whereIn('name', [
                    'documents.view', 'documents.create', 'documents.update', 'documents.save',
                ])->pluck('id'));
            }
            $ids = array_map(
                static fn (string $name): string => (string) $permissions[$name]->id,
                $names
            );

            $roles[$role]->permissions()->syncWithoutDetaching($ids);
        }
    }
}
