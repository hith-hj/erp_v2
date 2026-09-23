<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — InitializeOperationalDatabase (Step 7.6)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\InitializeOperationalDatabase;
use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->probeUri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'tenant-data-source',
        'tenant-operational-database',
    ]);
});

it('initialises the operational connection for the selected data source', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('data_source', $dataSource->id)
        ->assertJsonPath('operational_database', $dataSource->path);
});

it('makes operational models usable on the selected data source', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    Route::middleware([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'tenant-data-source',
        'tenant-operational-database',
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

    // Each tenant's primary database, operational data source, user, and
    // access grant is created while the `primary` connection points at that
    // tenant's own database.
    create_tenant_primary_database($acme);
    $acmeDataSource = create_operational_data_source($acme);
    $acmeUser = create_tenant_user('admin@acme.test');
    grant_data_source_access($acmeUser, $acmeDataSource);

    create_tenant_primary_database($globex);
    $globexDataSource = create_operational_data_source($globex);
    $globexUser = create_tenant_user('admin@globex.test');
    grant_data_source_access($globexUser, $globexDataSource);

    // Write a row into ACME's operational database only.
    app(OperationalDatabaseManager::class)->initialize($acmeDataSource);
    Material::create(['name' => 'ACME Steel Plate']);

    Route::middleware([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'tenant-data-source',
        'tenant-operational-database',
    ])->get('/_materials', fn () => response()->json([
        'names' => Material::query()->pluck('name')->all(),
    ]));

    $this->actingAs($acmeUser, 'tenant')
        ->get('http://acme.localhost/_materials')
        ->assertOk()
        ->assertJsonPath('names', ['ACME Steel Plate']);

    // A Globex visitor arrives with a fresh session (their own host cookie):
    // the ACME data-source selection must not carry over.
    $this->flushSession();

    $this->actingAs($globexUser, 'tenant')
        ->get('http://globex.localhost/_materials')
        ->assertOk()
        ->assertJsonPath('names', []);
});

it('passes through when the tenant has no data source at all', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('data_source', null);
});

it('fails closed when the validated data source cannot be initialised', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $dataSource = create_operational_data_source($acme, ['status' => DatabaseStatus::SUSPENDED]);

    $request = Request::create('http://acme.localhost/_tenancy-probe');
    $request->attributes->set(IdentifyTenant::TENANT_ATTRIBUTE, $acme);
    $request->attributes->set(EnsureDataSourceAccess::DATA_SOURCE_ATTRIBUTE, $dataSource);

    $middleware = app(InitializeOperationalDatabase::class);

    expect(fn () => $middleware->handle($request, fn () => response('ok')))
        ->toThrow(HttpException::class);
});
