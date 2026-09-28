<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 3 — Context Services (Tests)
|--------------------------------------------------------------------------
*/

uses(Tests\TestCase::class);

it('TenantContext starts empty', function () {
    $context = app(App\Services\Tenancy\TenantContext::class);

    expect($context->tenant())->toBeNull();
    expect($context->hasTenant())->toBeFalse();
});

it('TenantContext stores and returns a tenant', function () {
    $tenant = App\Models\Central\Tenant::factory()->create([
        'name' => 'Acme Corp',
    ]);

    $context = app(App\Services\Tenancy\TenantContext::class);
    $context->setTenant($tenant);

    expect($context->tenant()->id)->toBe($tenant->id);
    expect($context->hasTenant())->toBeTrue();
});

it('TenantContext clear removes the tenant', function () {
    $tenant = App\Models\Central\Tenant::factory()->create();

    $context = app(App\Services\Tenancy\TenantContext::class);
    $context->setTenant($tenant);
    $context->clear();

    expect($context->tenant())->toBeNull();
    expect($context->hasTenant())->toBeFalse();
});

it('TenantContext replaces tenant on second setTenant', function () {
    $tenant1 = App\Models\Central\Tenant::factory()->create(['name' => 'First']);
    $tenant2 = App\Models\Central\Tenant::factory()->create(['name' => 'Second']);

    $context = app(App\Services\Tenancy\TenantContext::class);
    $context->setTenant($tenant1);
    $context->setTenant($tenant2);

    expect($context->tenant()->id)->toBe($tenant2->id);
});

it('OperationalDatabaseContext starts empty', function () {
    $context = app(App\Services\Tenancy\OperationalDatabaseContext::class);

    expect($context->operationalDatabase())->toBeNull();
    expect($context->hasOperationalDatabase())->toBeFalse();
});

it('OperationalDatabaseContext stores and returns a operational database', function () {
    $db = App\Models\Central\TenantDatabase::factory()->create();

    $context = app(App\Services\Tenancy\OperationalDatabaseContext::class);
    $context->setOperationalDatabase($db);

    expect($context->operationalDatabase()->id)->toBe($db->id);
    expect($context->hasOperationalDatabase())->toBeTrue();
});

it('OperationalDatabaseContext clear removes the operational database', function () {
    $db = App\Models\Central\TenantDatabase::factory()->create();

    $context = app(App\Services\Tenancy\OperationalDatabaseContext::class);
    $context->setOperationalDatabase($db);
    $context->clear();

    expect($context->operationalDatabase())->toBeNull();
    expect($context->hasOperationalDatabase())->toBeFalse();
});

it('tenant() helper returns null when context empty', function () {
    expect(tenant())->toBeNull();
});

it('tenant() helper returns current tenant from context', function () {
    $tenant = App\Models\Central\Tenant::factory()->create([
        'name' => 'Acme Corp',
    ]);

    app(App\Services\Tenancy\TenantContext::class)->setTenant($tenant);

    expect(tenant())->not->toBeNull();
    expect(tenant()->id)->toBe($tenant->id);
});

it('operationalDatabase() helper returns null when context empty', function () {
    expect(operationalDatabase())->toBeNull();
});

it('operationalDatabase() helper returns current operational database from context', function () {
    $db = App\Models\Central\TenantDatabase::factory()->create();

    app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($db);

    expect(operationalDatabase())->not->toBeNull();
    expect(operationalDatabase()->id)->toBe($db->id);
});

it('registers the context services as request-scoped singletons', function () {
    expect(app(App\Services\Tenancy\TenantContext::class))
        ->toBeInstanceOf(App\Services\Tenancy\TenantContext::class)
        ->toBe(app(App\Services\Tenancy\TenantContext::class))
        ->not->toBe(app(App\Services\Tenancy\OperationalDatabaseContext::class));

    expect(app(App\Services\Tenancy\OperationalDatabaseContext::class))
        ->toBeInstanceOf(App\Services\Tenancy\OperationalDatabaseContext::class)
        ->toBe(app(App\Services\Tenancy\OperationalDatabaseContext::class));
});
