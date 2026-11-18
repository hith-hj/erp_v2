<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — RBAC (Steps 8.3–8.4 / Spec §15)
|--------------------------------------------------------------------------
*/

use App\Models\Central\User as CentralUser;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Models\Primary\User;
use Database\Seeders\Primary\RbacSeeder;
use Database\Seeders\Primary\TenantSettingsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

uses(Tests\TestCase::class);

/**
 * A tenant user holding exactly the named role, granted exactly the named
 * permissions and nothing else.
 *
 * Grants are synced rather than attached, so the result never depends on what
 * the seeder (or another test) left on the shared role rows.
 *
 * @param  array<int, string>  $permissions
 */
function navRbacUser(string $role, array $permissions): User
{
    $user = create_tenant_user($role.'@acme.test');
    $model = Role::firstOrCreate(['name' => $role]);
    $model->permissions()->sync(
        array_map(
            static fn (string $name) => Permission::firstOrCreate(['name' => $name])->id,
            $permissions
        )
    );
    $user->roles()->sync([$model->id]);

    return $user->fresh();
}

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

it('configures separate central and tenant guards and providers', function () {
    expect(config('auth.defaults.guard'))->toBe('central')
        ->and(config('auth.guards.central.provider'))->toBe('central_users')
        ->and(config('auth.guards.tenant.provider'))->toBe('tenant_users');

    expect(Auth::guard('central')->getProvider()->getModel())->toBe(CentralUser::class)
        ->and(Auth::guard('tenant')->getProvider()->getModel())->toBe(User::class);

    // The providers are bound to their own physical databases.
    expect((new CentralUser)->getConnectionName())->toBe('central')
        ->and((new User)->getConnectionName())->toBe('primary');
});

it('seeds the tenant roles and permissions', function () {
    $seededRoles = Role::pluck('name')->all();
    $expectedRoles = RbacSeeder::ROLES;
    sort($seededRoles);
    sort($expectedRoles);

    $seededPermissions = Permission::pluck('name')->all();
    $expectedPermissions = RbacSeeder::PERMISSIONS;
    sort($seededPermissions);
    sort($expectedPermissions);

    expect($seededRoles)->toBe($expectedRoles)
        ->and($seededPermissions)->toBe($expectedPermissions);
});

it('grants database management only to admin and material permissions to manager', function () {
    $admin = Role::where('name', 'admin')->firstOrFail();
    $manager = Role::where('name', 'manager')->firstOrFail();
    $user = Role::where('name', 'user')->firstOrFail();

    expect($admin->permissions()->pluck('name')->all())
        ->toEqualCanonicalizing(RbacSeeder::GRANTS['admin'])
        ->and($manager->permissions()->pluck('name')->all())
        ->toEqualCanonicalizing(RbacSeeder::GRANTS['manager'])
        ->and($user->permissions()->count())->toBe(0);
});

it('seeds roles and permissions idempotently', function () {
    $this->seed(RbacSeeder::class);

    expect(Role::count())->toBe(count(RbacSeeder::ROLES))
        ->and(Permission::count())->toBe(count(RbacSeeder::PERMISSIONS));
});

it('gives job roles their intended capabilities without administrative or unrelated powers', function (string $roleName, array $allowed, array $denied) {
    $user = create_tenant_user();
    $role = Role::where('name', $roleName)->firstOrFail();
    $user->roles()->attach($role);

    foreach ($allowed as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeTrue($roleName.': '.$ability);
    }
    foreach (array_merge($denied, [
        'manage-users', 'users.export', 'databases.create', 'databases.select',
        'databases.manage-access', 'databases.delete', 'settings.update',
        'documents.correct', 'cash-postings.reverse', 'accounting.contribute',
    ]) as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse($roleName.': '.$ability);
    }
    expect($role->permissions->pluck('name')->diff(Permission::NAMES))->toHaveCount(0)
        ->and($role->permissions->contains(fn (Permission $permission): bool => str_ends_with($permission->name, '.*')))->toBeFalse();
})->with([
    'data entry' => ['data-entry', ['materials.create', 'partners.update', 'units.update', 'documents.create'], ['materials.delete', 'documents.save', 'documents.pay', 'stock.receipt']],
    'cash management' => ['cash-manager', ['cash-postings.deposit', 'cash-postings.withdrawal', 'cash-postings.transfer', 'partner-finance.receive', 'partner-finance.pay', 'documents.pay'], ['cashiers.create', 'documents.save', 'accounting.allocate']],
    'sales' => ['sales', ['documents.create', 'documents.update', 'documents.save', 'partners.create', 'stock.withdrawal'], ['documents.pay', 'documents.audit', 'documents.refund', 'stock.transfer']],
    'purchasing' => ['purchases', ['documents.create', 'documents.update', 'documents.save', 'materials.view', 'stock.receipt'], ['documents.pay', 'documents.check', 'documents.return', 'stock.transfer']],
    'warehouse' => ['warehouse-manager', ['inventories.create', 'inventories.assign', 'stock.receipt', 'stock.withdrawal', 'stock.transfer'], ['inventories.delete', 'documents.save', 'cash-postings.deposit']],
    'accounting' => ['accountant', ['accounting.allocate', 'accounts.view', 'documents.check', 'documents.audit', 'budgets.create', 'ledgers.export'], ['accounting.pay', 'cash-postings.withdrawal', 'documents.save', 'budgets.delete']],
]);

it('keeps job role assignments and customized grants when seeding again', function () {
    $role = Role::where('name', 'sales')->firstOrFail();
    $user = create_tenant_user();
    $user->roles()->attach($role);
    $extra = Permission::where('name', 'materials.export')->firstOrFail();
    $role->permissions()->attach($extra);
    $before = $role->permissions()->pluck('permissions.id')->sort()->values()->all();

    $this->seed(RbacSeeder::class);
    $this->seed(RbacSeeder::class);

    expect($role->permissions()->pluck('permissions.id')->sort()->values()->all())->toBe($before)
        ->and($user->roles()->where('roles.id', $role->id)->count())->toBe(1)
        ->and(Role::count())->toBe(count(RbacSeeder::ROLES));
});

it('expands wildcard permissions when answering hasPermission', function () {
    $admin = create_tenant_user('admin@acme.test');
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

    $manager = create_tenant_user('manager@acme.test');
    $manager->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    $plain = create_tenant_user('user@acme.test');
    $plain->roles()->attach(Role::where('name', 'user')->firstOrFail()->id);

    expect($admin->hasPermission('materials.view'))->toBeTrue()
        ->and($admin->hasPermission('materials.*'))->toBeTrue()
        ->and($admin->hasPermission('databases.select'))->toBeTrue()
        ->and($admin->hasPermission('databases.delete'))->toBeFalse();

    expect($manager->hasPermission('databases.select'))->toBeFalse()
        ->and($manager->hasPermission('users.view'))->toBeFalse();

    expect($plain->hasPermission('users.view'))->toBeFalse()
        ->and($plain->hasPermission('databases.*'))->toBeFalse();
});

it('answers hasRole and hasAnyRole', function () {
    $user = create_tenant_user();
    $user->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    expect($user->hasRole('manager'))->toBeTrue()
        ->and($user->hasAnyRole(['admin', 'manager']))->toBeTrue()
        ->and($user->hasAnyRole(['admin', 'user']))->toBeFalse();
});

it('never grants database deletion through admin wildcard or direct permissions', function () {
    $admin = navRbacUser('admin', ['databases.*']);
    $manager = navRbacUser('database-manager', ['databases.*']);
    $direct = create_tenant_user('direct@acme.test');
    $direct->permissions()->attach(Permission::create(['name' => 'databases.delete']));

    foreach ([$admin, $manager, $direct] as $user) {
        expect($user->hasPermission('databases.delete'))->toBeFalse()
            ->and(Gate::forUser($user)->allows('databases.delete'))->toBeFalse();
    }
    expect(Gate::forUser($admin)->allows('databases.create'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('databases.create'))->toBeTrue();
});

it('authorises administrative abilities through permissions and the admin role', function () {
    $manager = create_tenant_user('manager@acme.test');
    $manager->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    $plain = create_tenant_user('user@acme.test');
    $plain->roles()->attach(Role::where('name', 'user')->firstOrFail()->id);

    expect(Gate::forUser($manager)->allows('databases.create'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('manage-users'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('databases.create'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('manage-users'))->toBeFalse();
});

it('resolves a raw permission ability named by a can: middleware to the stored grant', function () {
    // `Route::can('materials.view')` installs `can:materials.view`; its policy
    // resolves the stored permission, so a route (and the
    // side-nav entry derived from it) follows the tenant's RBAC.
    $manager = create_tenant_user('manager@acme.test');
    $manager->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    $plain = create_tenant_user('user@acme.test');
    $plain->roles()->attach(Role::where('name', 'user')->firstOrFail()->id);

    expect(Gate::forUser($manager)->allows('materials.view'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('materials.create'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('databases.*'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('materials.view'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('users.*'))->toBeFalse();
});

it('treats a write verb as implying the resource read verb, and only that way round', function () {
    $writer = navRbacUser('writer', ['materials.create']);
    $reader = navRbacUser('reader', ['materials.view']);

    // create/update/delete/archive/restore all satisfy `materials.view`: acting
    // on a record one may not view is never useful.
    expect($writer->hasPermission('materials.view'))->toBeTrue()
        ->and($writer->hasPermission('materials.create'))->toBeTrue();

    // The implication is strictly one-directional — a reader never gains a
    // write verb.
    expect($reader->hasPermission('materials.view'))->toBeTrue()
        ->and($reader->hasPermission('materials.create'))->toBeFalse()
        ->and($reader->hasPermission('materials.update'))->toBeFalse()
        ->and($reader->hasPermission('materials.delete'))->toBeFalse();
});

it('grants an ability from any ancestor wildcard', function () {
    $deep = navRbacUser('deep', ['catalogue.materials.*']);

    // `catalogue.materials.*` covers its own verbs, including ones the map only
    // anticipates (archive), but reaches nothing outside its subtree.
    expect($deep->hasPermission('catalogue.materials.view'))->toBeTrue()
        ->and($deep->hasPermission('catalogue.materials.archive'))->toBeTrue()
        ->and($deep->hasPermission('catalogue.materials.update'))->toBeTrue()
        ->and($deep->hasPermission('catalogue.other.view'))->toBeFalse();
});

it('lets a top-level wildcard satisfy every ancestor ability of that resource', function () {
    $broad = navRbacUser('broad', ['catalogue.*']);

    expect($broad->hasPermission('catalogue.materials.view'))->toBeTrue()
        ->and($broad->hasPermission('catalogue.materials.create'))->toBeTrue()
        ->and($broad->hasPermission('catalogue.orders.view'))->toBeTrue();
});

it('never bypasses the explicit operational database grant, not even for admins', function () {
    $admin = create_tenant_user('admin@acme.test');
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

    $tenant = App\Models\Central\Tenant::factory()->create();
    app(App\Services\Tenancy\TenantContext::class)->setTenant($tenant);
    $operationalDatabase = App\Models\Central\TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => App\Enums\DatabaseType::OPERATIONAL,
        'status' => App\Enums\DatabaseStatus::ACTIVE,
    ]);
    $other = App\Models\Central\TenantDatabase::factory()->create(['tenant_id' => $tenant->id]);

    expect(Gate::forUser($admin)->allows('databases.create'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('select-database', $operationalDatabase))->toBeFalse();

    grant_operational_database_access($admin, $operationalDatabase);

    expect(Gate::forUser($admin)->allows('select-database', $operationalDatabase))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('select-database', $other))->toBeFalse();
});

it('seeds tenant settings idempotently', function () {
    $this->seed(TenantSettingsSeeder::class);
    $this->seed(TenantSettingsSeeder::class);

    expect(TenantSetting::count())->toBe(count(TenantSettingsSeeder::DEFAULTS));
});

it('reuses loaded roles and permissions and refreshes grants with the user', function () {
    $user = navRbacUser('cached-reader', ['materials.view']);
    $connection = $user->getConnection();
    $connection->enableQueryLog();
    $connection->flushQueryLog();
    expect($user->hasPermission('materials.view'))->toBeTrue();
    $initial = count($connection->getQueryLog());
    for ($i = 0; $i < 5; $i++) {
        expect($user->hasRole('cached-reader'))->toBeTrue()
            ->and($user->hasAnyRole(['cached-reader']))->toBeTrue()
            ->and($user->hasPermission('materials.create'))->toBeFalse();
    }
    expect(count($connection->getQueryLog()))->toBe($initial);
    $connection->disableQueryLog();
    Role::where('name', 'cached-reader')->firstOrFail()->permissions()->detach();
    expect($user->fresh()->hasPermission('materials.view'))->toBeFalse();
});
