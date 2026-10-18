<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — Per-context session stores (Step 8.2) + tenant attribution
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\ConfigureSessionContext;
use App\Models\Central\Tenant;
use App\Services\Tenancy\TenantContext;
use App\Services\Tenancy\TenantSessionHandler;
use App\Services\Tenancy\TenantSessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

it('uses the central session table on the central host', function () {
    $uri = tenancy_probe_route(['web', 'central-host']);

    $this->get('http://'.central_host().$uri)
        ->assertOk()
        ->assertJsonPath('session_table', 'central_sessions')
        ->assertJsonPath('session_connection', 'central');
});

it('uses the tenant session table on a tenant host', function () {
    $uri = tenancy_probe_route(['web', 'tenant-host']);

    $this->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('session_table', 'tenant_sessions')
        ->assertJsonPath('session_connection', 'central');
});

it('selects the session context from the host only', function () {
    expect(ConfigureSessionContext::contextFor(central_host()))->toBe('central')
        ->and(ConfigureSessionContext::contextFor(mb_strtoupper(central_host()).':8080'))->toBe('central')
        ->and(ConfigureSessionContext::contextFor('acme.localhost'))->toBe('tenant')
        ->and(ConfigureSessionContext::contextFor('globex.localhost'))->toBe('tenant')
        ->and(ConfigureSessionContext::contextFor(null))->toBe('tenant');
});

it('keeps the central and tenant session tables physically distinct', function () {
    $central = config('session.tables.central');
    $tenant = config('session.tables.tenant');

    expect($central)->not->toBe($tenant)
        ->and(Schema::connection('central')->hasTable($central))->toBeTrue()
        ->and(Schema::connection('central')->hasTable($tenant))->toBeTrue();
});

it('never uses a wildcard session domain', function () {
    // Host-only cookies: a tenant session must not be sent to another tenant
    // subdomain (Spec §27, Step 15.7).
    expect(config('session.domain'))->toBeNull();
});

/**
 * Point the session store at the tenant table and return a handler for it.
 *
 * Exercising the handler directly is deliberate: going through a full HTTP
 * request to observe a *persisted* row couples this assertion to session
 * lifecycle details (id regeneration, terminate ordering) that are not what is
 * being verified here. The behaviour under test is "a write records the tenant
 * that owns it".
 */
function tenant_session_handler(): TenantSessionHandler
{
    config([
        'session.driver' => 'database',
        'session.table' => (string) config('session.tables.tenant'),
        'session.connection' => (string) config('session.connections.tenant'),
    ]);

    return new TenantSessionHandler(
        DB::connection((string) config('session.connections.tenant')),
        (string) config('session.tables.tenant'),
        (int) config('session.lifetime'),
        app(),
    );
}

it('records the owning tenant on every session it writes', function () {
    $tenant = Tenant::factory()->create();

    app(TenantContext::class)->setTenant($tenant);

    $handler = tenant_session_handler();
    $handler->write('01ARZ3NDEKTSV4RRFFQ69G5FAV', 'payload-one');

    $table = (string) config('session.tables.tenant');

    expect(DB::connection('central')->table($table)
        ->where('id', '01ARZ3NDEKTSV4RRFFQ69G5FAV')
        ->value('tenant_id'))->toBe($tenant->id);
});

it('records no tenant for a session written before the tenant was identified', function () {
    // The column is nullable by design: a row written outside a tenant request
    // must not fail, it simply carries no attribution.
    $handler = tenant_session_handler();
    $handler->write('01ARZ3NDEKTSV4RRFFQ69G5FAB', 'payload-two');

    $table = (string) config('session.tables.tenant');

    expect(DB::connection('central')->table($table)
        ->where('id', '01ARZ3NDEKTSV4RRFFQ69G5FAB')
        ->value('tenant_id'))->toBeNull();
});

it('revokes every session of one tenant without touching another', function () {
    $acme = Tenant::factory()->create();
    $globex = Tenant::factory()->create();

    foreach ([['acme-1', $acme], ['acme-2', $acme], ['globex-1', $globex]] as [$id, $tenant]) {
        app(TenantContext::class)->setTenant($tenant);

        // A fresh handler per write: the parent class only ever sets its
        // `exists` flag to true and never back to false, so one reused instance
        // would take the UPDATE branch for every later id and insert nothing.
        tenant_session_handler()->write($id, 'payload');
    }

    $manager = app(TenantSessionManager::class);
    $table = (string) config('session.tables.tenant');

    expect($manager->countFor($acme))->toBe(2)
        ->and($manager->countFor($globex))->toBe(1);

    // Revoking ACME must leave Globex's session intact.
    expect($manager->revokeFor($acme))->toBe(2);

    expect($manager->countFor($acme))->toBe(0)
        ->and($manager->countFor($globex))->toBe(1)
        ->and(DB::connection('central')->table($table)->where('id', 'globex-1')->exists())->toBeTrue();
});

it('prunes sessions that predate tenant attribution', function () {
    $tenant = Tenant::factory()->create();

    tenant_session_handler()->write('01ARZ3NDEKTSV4RRFFQ69G5FAC', 'orphan');

    app(TenantContext::class)->setTenant($tenant);
    tenant_session_handler()->write('01ARZ3NDEKTSV4RRFFQ69G5FAD', 'attributed');

    $manager = app(TenantSessionManager::class);

    expect($manager->pruneUnattributed())->toBe(1)
        ->and($manager->countFor($tenant))->toBe(1);
});

/**
 * Revocation is a *central admin* operation: "delete this tenant" is pressed on
 * the central host, where the request's own session context — and therefore the
 * mutable `session.table` / `session.connection` config — points at
 * `central_sessions`. A manager that resolves that mutable config goes looking
 * for the tenant's rows in the central table, where they are not: on SQLite the
 * `tenant_id` filter simply matches nothing and every session of a deleted
 * tenant survives silently, while on MySQL the query aborts the teardown
 * outright. The store this class manages is the *tenant* one, whatever the
 * current request happens to be.
 */
it('revokes tenant sessions even when the current request is a central one', function () {
    config([
        'session.table' => (string) config('session.tables.central'),
        'session.connection' => (string) config('session.connections.central'),
    ]);

    $acme = Tenant::factory()->create();
    $globex = Tenant::factory()->create();

    create_tenant_session('acme-session-1', $acme);
    create_tenant_session('acme-session-2', $acme);
    create_tenant_session('globex-session-1', $globex);

    $manager = app(TenantSessionManager::class);

    expect($manager->countFor($acme))->toBe(2)
        ->and($manager->revokeFor($acme))->toBe(2)
        ->and($manager->countFor($acme))->toBe(0)
        ->and($manager->countFor($globex))->toBe(1);
});

it('never revokes central operator sessions when revoking a tenant', function () {
    config([
        'session.table' => (string) config('session.tables.central'),
        'session.connection' => (string) config('session.connections.central'),
    ]);

    $tenant = Tenant::factory()->create();

    create_tenant_session('tenant-session-1', $tenant);

    // A central operator session, which must survive: revoking a tenant is not
    // a way of signing administrators out of the central registry.
    DB::connection((string) config('session.connections.central'))
        ->table((string) config('session.tables.central'))
        ->insert([
            'id' => 'central-session-1',
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'payload',
            'last_activity' => now()->getTimestamp(),
        ]);

    app(TenantSessionManager::class)->revokeFor($tenant);

    expect(DB::connection('central')->table('central_sessions')
        ->where('id', 'central-session-1')->exists())->toBeTrue();
});

it('cannot read overwrite or destroy another tenants session', function () {
    $acme = Tenant::factory()->create();
    $globex = Tenant::factory()->create();
    app(TenantContext::class)->setTenant($acme);
    tenant_session_handler()->write('shared-id', 'acme-secret');

    app(TenantContext::class)->setTenant($globex);
    $handler = tenant_session_handler();
    expect($handler->read('shared-id'))->toBe('');
    $handler->write('shared-id', 'globex-payload');
    $handler->destroy('shared-id');

    app(TenantContext::class)->setTenant($acme);
    expect(tenant_session_handler()->read('shared-id'))->toBe('acme-secret');
});

it('does not trust unattributed sessions or stale tenant context over the request host', function () {
    tenant_session_handler()->write('legacy-session', 'legacy-secret');
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->setTenant($tenant);

    expect(tenant_session_handler()->read('legacy-session'))->toBe('');
    tenant_session_handler()->write('owned-session', 'owned-secret');

    app('request')->attributes->set(ConfigureSessionContext::TENANT_ID_ATTRIBUTE, null);
    expect(tenant_session_handler()->read('owned-session'))->toBe('');
});

it('persists tenant ownership after request context teardown using the registered driver', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    config(['session.driver' => 'database']);
    Route::middleware(['web', 'tenant-host', 'tenant-identify'])->get('/_session-write', function () {
        session()->put('probe', 'value');

        return response('ok');
    });

    $this->get('http://acme.localhost/_session-write')->assertOk();

    expect(app('session')->driver()->getHandler())->toBeInstanceOf(TenantSessionHandler::class)
        ->and(DB::connection('central')->table('tenant_sessions')->where('tenant_id', $tenant->id)->count())->toBe(1);

    $this->get('http://'.central_host().'/login')->assertOk();
    expect(DB::connection('central')->table('central_sessions')->count())->toBe(1);
});
