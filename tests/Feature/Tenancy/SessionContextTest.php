<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — Per-context session stores (Step 8.2)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\ConfigureSessionContext;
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
