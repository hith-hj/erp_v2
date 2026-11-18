<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Primary\Role;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->user = create_tenant_user('dashboard@acme.test');
    $this->actingAs($this->user, 'tenant');
    $this->url = 'http://acme.localhost/dashboard';
});

it('shows only active granted databases and their combined storage', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $allowed = create_operational_database($this->tenant, ['name' => 'Visible records', 'size_bytes' => 2097152]);
    $inactive = create_operational_database($this->tenant, ['name' => 'Suspended records', 'status' => DatabaseStatus::SUSPENDED]);
    create_operational_database($this->tenant, ['name' => 'Private records', 'size_bytes' => 99999999]);
    grant_operational_database_access($this->user, $allowed);
    grant_operational_database_access($this->user, $inactive);

    $this->get($this->url)->assertOk()->assertSee('Visible records')->assertDontSee('Suspended records')
        ->assertDontSee('Private records')->assertSee('2.000 MB')
        ->assertViewHas('accessibleOperationalDatabaseCount', 1)
        ->assertViewHas('accessibleStorageBytes', 2097152);
});

it('works without an operational connection or a database grant', function () {
    $operationalQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$operationalQueries) {
        if ($query->connectionName === 'operational') {
            $operationalQueries[] = $query->sql;
        }
    });
    $this->get($this->url)->assertOk()->assertSee('Contact your administrator to enable access')
        ->assertSee('No database selected')->assertDontSee('Team overview')
        ->assertDontSee('Manage your team and their database access.')
        ->assertViewHas('activeUserCount', 0);
    expect($operationalQueries)->toBe([]);
});

it('shows operational shortcuts only with a valid selection and the matching permission', function () {
    $database = create_operational_database($this->tenant);
    grant_operational_database_access($this->user, $database);
    $this->user->roles()->attach(Role::where('name', 'data-entry')->firstOrFail());
    $this->user->permissions()->attach(App\Models\Primary\Permission::where('name', 'databases.view')->firstOrFail());
    $this->get($this->url)->assertOk()->assertSee('Browse and maintain records in your selected database.');
    $this->withSession([RequireOperationalDatabase::SESSION_KEY => $database->id])->get($this->url)
        ->assertOk()->assertSee('Browse and maintain records in your selected database.');
    $database->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->get($this->url)->assertOk()->assertSee('No database selected')
        ->assertDontSee('Browse and maintain records in your selected database.');
});

it('limits database previews while keeping complete counts', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    for ($index = 1; $index <= 6; $index++) {
        $database = create_operational_database($this->tenant, ['name' => 'Workspace '.$index, 'is_default' => false]);
        grant_operational_database_access($this->user, $database);
    }
    $this->get($this->url)->assertOk()->assertSee('Showing 5 of 6 databases.')
        ->assertViewHas('dashboardDatabases', fn ($databases) => $databases->count() === 5)
        ->assertViewHas('accessibleOperationalDatabaseCount', 6);
});

it('shows administrators team counts excluding deleted accounts and supports Arabic', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $suspended = create_tenant_user('suspended@acme.test');
    $suspended->forceFill(['is_active' => false])->save();
    create_tenant_user('deleted@acme.test')->delete();
    $this->get($this->url)->assertOk()->assertSee('Team overview')
        ->assertViewHas('activeUserCount', 1)->assertViewHas('suspendedUserCount', 1);
    $this->withSession(['locale' => 'ar'])->get($this->url)->assertOk()
        ->assertSee('lang="ar" dir="rtl"', false)->assertSee('إجراءات سريعة')
        ->assertSee('نظرة عامة على الفريق')->assertDontSee('No databases available yet');
});
