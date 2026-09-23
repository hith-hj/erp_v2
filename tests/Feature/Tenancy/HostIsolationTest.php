<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — EnsureCentralHost / EnsureTenantHost (Steps 7.1–7.2)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsureTenantHost;
use App\Providers\TenancyServiceProvider;

it('registers every tenancy middleware alias', function () {
    $aliases = app('router')->getMiddleware();

    foreach (TenancyServiceProvider::MIDDLEWARE_ALIASES as $alias => $class) {
        expect($aliases[$alias] ?? null)->toBe($class);
    }
});

it('serves central routes on the central host only', function () {
    $uri = tenancy_probe_route(['central-host']);

    $this->get('http://'.central_host().$uri)
        ->assertOk()
        ->assertJsonPath('tenant', null);

    $this->get('http://acme.localhost'.$uri)->assertNotFound();
    $this->get('http://globex.localhost'.$uri)->assertNotFound();
});

it('accepts case, port and trailing-dot variants of the central host', function () {
    $uri = tenancy_probe_route(['central-host']);

    $host = mb_strtoupper(central_host());

    $this->get('http://'.$host.':8080'.$uri)->assertOk();
    $this->get('http://'.$host.'.'.$uri)->assertOk();
});

it('rejects the central host on tenant routes', function () {
    $uri = tenancy_probe_route(['tenant-host']);

    $this->get('http://'.central_host().$uri)->assertNotFound();

    $tenant = create_tenant_with_domain('acme.localhost');

    $this->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', null); // tenant-host alone does not identify

    expect($tenant->exists)->toBeTrue();
});

it('normalizes hosts before comparing them', function () {
    expect(normalize_host('ACME.Localhost:8080'))->toBe('acme.localhost')
        ->and(normalize_host('acme.localhost.'))->toBe('acme.localhost')
        ->and(normalize_host(' ACME.LocalHost '))->toBe('acme.localhost')
        ->and(normalize_host(null))->toBe('')
        ->and(normalize_host(''))->toBe('');

    expect(is_central_host(mb_strtoupper(central_host())))->toBeTrue()
        ->and(is_central_host('acme.localhost'))->toBeFalse()
        ->and(is_central_host(null))->toBeFalse();
});

it('uses the configured central host, never request input', function () {
    config()->set('app.central_host', 'admin.example.test');

    expect(central_host())->toBe('admin.example.test')
        ->and(is_central_host('admin.example.test'))->toBeTrue()
        ->and(is_central_host('admin.localhost'))->toBeFalse();
});
