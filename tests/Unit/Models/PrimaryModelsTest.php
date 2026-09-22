<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 5 — Primary Schema & Models (Tests)
|--------------------------------------------------------------------------
*/

use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

it('creates every primary schema table on the primary connection', function () {
    $tables = [
        'users',
        'roles',
        'permissions',
        'role_user',
        'permission_role',
        'tenant_settings',
        'user_database_access',
    ];

    $missing = array_values(array_filter(
        $tables,
        fn (string $table): bool => ! Schema::connection('primary')->hasTable($table)
    ));

    expect($missing)->toBeEmpty();
});

it('binds every primary model to the primary connection', function () {
    expect((new User)->getConnectionName())->toBe('primary')
        ->and((new Role)->getConnectionName())->toBe('primary')
        ->and((new Permission)->getConnectionName())->toBe('primary')
        ->and((new TenantSetting)->getConnectionName())->toBe('primary')
        ->and((new UserDatabaseAccess)->getConnectionName())->toBe('primary');
});

it('creates a user with a ulid key and a hashed password', function () {
    $user = User::create([
        'name' => 'Ada Lovelace',
        'email' => 'ada@acme.test',
        'password' => 'secret',
    ]);

    expect(Str::isUlid($user->id))->toBeTrue()
        ->and($user->id)->toHaveLength(26)
        ->and($user->getRawOriginal('password'))->toStartWith('$2y$');

    // Round-trips through a fresh fetch from the database.
    expect(User::find($user->id)->email)->toBe('ada@acme.test');
});

it('enforces a unique email on users', function () {
    User::create(['name' => 'Ada', 'email' => 'ada@acme.test', 'password' => 'secret']);

    expect(fn () => User::create([
        'name' => 'Ada Again',
        'email' => 'ada@acme.test',
        'password' => 'secret',
    ]))->toThrow(QueryException::class);
});

it('enforces unique names on roles and permissions', function () {
    Role::create(['name' => 'admin']);
    Permission::create(['name' => 'users.*']);

    expect(fn () => Role::create(['name' => 'admin']))
        ->toThrow(QueryException::class);

    expect(fn () => Permission::create(['name' => 'users.*']))
        ->toThrow(QueryException::class);
});

it('assigns roles to users and answers hasRole', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@acme.test', 'password' => 'secret']);
    $admin = Role::create(['name' => 'admin']);
    Role::create(['name' => 'manager']);

    $user->roles()->attach($admin->id);

    expect($user->hasRole('admin'))->toBeTrue()
        ->and($user->hasRole('manager'))->toBeFalse()
        ->and($user->roles()->count())->toBe(1);
});

it('rejects duplicate role assignments', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@acme.test', 'password' => 'secret']);
    $role = Role::create(['name' => 'admin']);

    $user->roles()->attach($role->id);

    expect(fn () => $user->roles()->attach($role->id))
        ->toThrow(QueryException::class);
});

it('links permissions to roles in both directions', function () {
    $role = Role::create(['name' => 'admin']);
    $permission = Permission::create(['name' => 'databases.select']);

    $role->permissions()->attach($permission->id);

    expect($role->permissions()->where('name', 'databases.select')->exists())->toBeTrue()
        ->and($permission->roles()->where('name', 'admin')->exists())->toBeTrue();
});

it('stores tenant settings under a unique key', function () {
    TenantSetting::create(['key' => 'theme', 'value' => 'dark']);

    expect(TenantSetting::where('key', 'theme')->value('value'))->toBe('dark');

    expect(fn () => TenantSetting::create(['key' => 'theme', 'value' => 'light']))
        ->toThrow(QueryException::class);
});

it('grants and denies operational database access through user_database_access', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@acme.test', 'password' => 'secret']);
    $tenant = Tenant::factory()->create();

    $germany = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'germany',
    ]);
    $france = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'france',
    ]);

    expect($user->canAccessDatabase($germany))->toBeFalse();

    UserDatabaseAccess::create([
        'user_id' => $user->id,
        'tenant_database_id' => $germany->id,
    ]);

    expect($user->canAccessDatabase($germany))->toBeTrue()
        ->and($user->canAccessDatabase($france))->toBeFalse()
        ->and($user->databases()->count())->toBe(1);
});

it('treats tenant_database_id as a logical reference without a cross-database foreign key', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@acme.test', 'password' => 'secret']);

    // No matching row exists in central.tenant_databases — the reference is
    // logical only and must still be accepted (Step 5.8).
    UserDatabaseAccess::create([
        'user_id' => $user->id,
        'tenant_database_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ]);

    expect(UserDatabaseAccess::count())->toBe(1);
});

it('enforces real foreign keys on the role_user pivot', function () {
    $role = Role::create(['name' => 'admin']);

    expect(fn () => DB::connection('primary')->table('role_user')->insert([
        'role_id' => $role->id,
        'user_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ]))->toThrow(QueryException::class);
});
