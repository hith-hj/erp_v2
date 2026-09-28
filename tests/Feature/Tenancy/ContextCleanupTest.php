<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 15 — Context cleanup (Step 15.14 / Spec §22, §29, §36)
|--------------------------------------------------------------------------
|
| "After request: TenantContext, OperationalDatabaseContext, cache prefix, queue scope,
|  storage root all reset. Next request (different tenant) starts clean."
|
| Verified through `clear-tenancy-context`, which is outermost in both route
| groups and therefore unwinds last (Step 15.14).
|
*/

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Tenancy\ProbeJob;

const TENANT_PROBE_MIDDLEWARE = [
    'clear-tenancy-context',
    'web',
    'tenant-host',
    'tenant-identify',
    'tenant-primary-database',
    'scoped-cache',
    'scoped-queue',
    'scoped-storage',
];

it('clears both contexts once the response has been produced', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $uri = tenancy_probe_route(TENANT_PROBE_MIDDLEWARE, '/_tenant-probe');

    // During the request the tenant is fully resolved…
    $this->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);

    // …and afterwards nothing tenant-scoped is left in the process.
    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull()
        ->and(app(TenantContext::class)->hasTenant())->toBeFalse()
        ->and(app(OperationalDatabaseContext::class)->hasOperationalDatabase())->toBeFalse();
});

it('clears the operational database context too', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $operationalDatabase = create_operational_database($acme);

    $user = create_tenant_user();
    grant_operational_database_access($user, $operationalDatabase);

    $uri = tenancy_probe_route([
        ...TENANT_PROBE_MIDDLEWARE,
        'require-operational-database',
        'open-operational-database',
    ], '/_ds-probe');

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('resolved_operational_database', $operationalDatabase->id);

    expect(operationalDatabase())->toBeNull();
});

it('never carries one tenant into the next request', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($acme);
    create_tenant_primary_database($globex);

    $tenantUri = tenancy_probe_route(TENANT_PROBE_MIDDLEWARE, '/_tenant-probe');
    $centralUri = tenancy_probe_route(['clear-tenancy-context', 'web', 'central-host'], '/_central-probe');

    $this->get('http://acme.localhost'.$tenantUri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);

    // The central probe deliberately carries *no* tenancy middleware: the only
    // thing that can keep it tenant-free is the previous request's cleanup.
    $this->get('http://'.central_host().$centralUri)
        ->assertOk()
        ->assertJsonPath('tenant', null);

    // A different tenant next starts from scratch.
    $this->get('http://globex.localhost'.$tenantUri)
        ->assertOk()
        ->assertJsonPath('tenant', $globex->id);
});

it('resets the cache prefix and storage roots back to the central scope', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $operationalDatabase = create_operational_database($acme);

    $user = create_tenant_user();
    grant_operational_database_access($user, $operationalDatabase);

    $uri = tenancy_probe_route([...TENANT_PROBE_MIDDLEWARE, 'require-operational-database', 'open-operational-database'], '/_scope-probe');

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('resolved_operational_database', $operationalDatabase->id);

    expect(config('cache.stores.'.config('cache.default').'.prefix'))->toBe('central:')
        ->and(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'))
        ->and(config('filesystems.disks.public.root'))->toBe(storage_path('app/public'));

    // …and the managers agree, so the very next write is centrally scoped.
    expect(app(TenantAwareCacheManager::class)->prefix())->toBe('central:');
});

it('leaves the queue scope on a central job after a tenant request', function () {
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => ['database/migrations'],
        '--force' => true,
    ]);

    config()->set('queue.connections.central_database', [
        'driver' => 'database',
        'connection' => 'central',
        'table' => 'jobs',
        'queue' => 'default',
        'retry_after' => 90,
        'after_commit' => false,
    ]);

    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $uri = tenancy_probe_route(TENANT_PROBE_MIDDLEWARE, '/_tenant-probe');

    $this->get('http://acme.localhost'.$uri)->assertOk();

    // The payload hook reads the context *live*: with the context cleared the
    // next job is dispatched in the central scope with no tenant attached.
    Queue::connection('central_database')->push(new ProbeJob);

    $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);

    expect($payload)->not->toHaveKey('tenant_ulid')
        ->and($payload)->not->toHaveKey('operational_database_ulid');
});

it('clears the scope even when the request fails', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    // tenant-identify aborts with 404 on an unknown domain, and with 403 for a
    // suspended tenant — either way the cleanup still runs.
    create_tenant_with_domain('suspended.localhost', ['status' => App\Enums\TenantStatus::SUSPENDED]);

    $uri = tenancy_probe_route(TENANT_PROBE_MIDDLEWARE, '/_tenant-probe');

    $this->get('http://suspended.localhost'.$uri)->assertForbidden();

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull();
});
