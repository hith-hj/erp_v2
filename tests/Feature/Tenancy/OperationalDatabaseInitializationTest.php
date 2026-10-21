<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — ConnectOperationalDatabase (Step 7.6)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Http\Middleware\ConnectOperationalDatabase;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Operational\Material;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->probeUri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'require-operational-database',
        'open-operational-database',
    ]);
});

it('initialises the operational connection for the selected operational database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $operationalDatabase = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('resolved_operational_database', $operationalDatabase->id)
        ->assertJsonPath('operational_database', $operationalDatabase->path);
});

it('makes operational models usable on the selected operational database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $operationalDatabase = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    Route::middleware([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'require-operational-database',
        'open-operational-database',
    ])->get('/_materials', fn () => response()->json([
        'count' => Material::query()->count(),
        'table' => (new Material)->getTable(),
    ]));

    Material::create(['name' => 'Steel Plate']);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost/_materials')
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('table', 'materials');
});

it('keeps operational data isolated between tenants', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    // Each tenant's primary database, operational database, user, and
    // access grant is created while the `primary` connection points at that
    // tenant's own database.
    create_tenant_primary_database($acme);
    $acmeOperationalDatabase = create_operational_database($acme);
    $acmeUser = create_tenant_user('admin@acme.test');
    grant_operational_database_access($acmeUser, $acmeOperationalDatabase);

    create_tenant_primary_database($globex);
    $globexOperationalDatabase = create_operational_database($globex);
    $globexUser = create_tenant_user('admin@globex.test');
    grant_operational_database_access($globexUser, $globexOperationalDatabase);

    // Write a row into ACME's operational database only.
    app(TenantConnectionManager::class)->initialize($acmeOperationalDatabase);
    Material::create(['name' => 'ACME Steel Plate']);

    Route::middleware([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'require-operational-database',
        'open-operational-database',
    ])->get('/_materials', fn () => response()->json([
        'names' => Material::query()->pluck('name')->all(),
    ]));

    $this->actingAs($acmeUser, 'tenant')
        ->get('http://acme.localhost/_materials')
        ->assertOk()
        ->assertJsonPath('names', ['ACME Steel Plate']);

    // A Globex visitor arrives with a fresh session (their own host cookie):
    // the ACME operational database selection must not carry over.
    $this->flushSession();

    $this->actingAs($globexUser, 'tenant')
        ->get('http://globex.localhost/_materials')
        ->assertOk()
        ->assertJsonPath('names', []);
});

it('rejects operational requests when the tenant has no database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('rejects an unselected database when no active default is configured', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $database = create_operational_database($acme, ['is_default' => false]);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $database);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);

    $this->withSession([RequireOperationalDatabase::SESSION_KEY => $database->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('does not continue connection middleware without a validated database', function () {
    $request = Request::create('http://acme.localhost/_tenancy-probe');
    $continued = false;

    try {
        app(ConnectOperationalDatabase::class)->handle($request, function () use (&$continued) {
            $continued = true;

            return response('ok');
        });
        test()->fail('Expected the missing database to stop the request.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(409);
    }

    expect($continued)->toBeFalse();
});

it('fails closed when the validated operational database cannot be initialised', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $operationalDatabase = create_operational_database($acme, ['status' => DatabaseStatus::SUSPENDED]);

    $request = Request::create('http://acme.localhost/_tenancy-probe');
    $request->attributes->set(IdentifyTenant::TENANT_ATTRIBUTE, $acme);
    $request->attributes->set(RequireOperationalDatabase::OPERATIONAL_DATABASE_ATTRIBUTE, $operationalDatabase);

    $middleware = app(ConnectOperationalDatabase::class);

    expect(fn () => $middleware->handle($request, fn () => response('ok')))
        ->toThrow(HttpException::class);
});
