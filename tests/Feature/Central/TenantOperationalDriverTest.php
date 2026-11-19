<?php

declare(strict_types=1);

use App\Actions\Databases\AddOperationalDatabase;
use App\Enums\DatabaseDriver;
use App\Models\Central\Tenant;
use App\Models\Primary\Role;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->database = create_operational_database($this->tenant);
    $this->url = 'http://'.central_host().'/tenants/'.$this->tenant->id.'/operational-driver';
});

it('defaults tenants to SQLite and lets platform administrators change the preference without migrating records', function () {
    expect($this->tenant->operational_database_driver)->toBe(DatabaseDriver::SQLITE);
    $before = $this->database->getAttributes();
    $this->actingAs($this->admin, 'central')->patch($this->url, ['operational_database_driver' => 'mysql'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->tenant->fresh()->operational_database_driver)->toBe(DatabaseDriver::MYSQL)
        ->and($this->database->fresh()->getAttributes())->toBe($before)
        ->and($this->tenant->primaryDatabase()->driver)->toBe(DatabaseDriver::SQLITE);
    $this->get('http://'.central_host().'/tenants/'.$this->tenant->id)->assertOk()
        ->assertSee('name="operational_database_driver"', false)->assertSee('Changing this setting does not migrate data.');
});

it('rejects invalid driver settings', function () {
    $this->actingAs($this->admin, 'central')->patch($this->url, ['operational_database_driver' => 'postgres'])
        ->assertSessionHasErrors('operational_database_driver');
    expect($this->tenant->fresh()->operational_database_driver)->toBe(DatabaseDriver::SQLITE);
});

it('does not allow tenant administrators to change the central preference', function () {
    $user = create_tenant_user();
    $user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));
    $this->actingAs($user, 'tenant')->patch($this->url, ['operational_database_driver' => 'mysql'])->assertRedirect();
    $this->patch('http://acme.localhost/tenants/'.$this->tenant->id.'/operational-driver', ['operational_database_driver' => 'mysql'])->assertNotFound();
    expect($this->tenant->fresh()->operational_database_driver)->toBe(DatabaseDriver::SQLITE);
});

it('uses the current tenant preference rather than a stale tenant or requested driver for new databases', function () {
    $this->tenant->update(['operational_database_driver' => 'mysql']);
    $stale = Tenant::findOrFail($this->tenant->id);
    $this->tenant->update(['operational_database_driver' => 'sqlite']);
    $database = app(AddOperationalDatabase::class)->handle($stale, DatabaseDriver::MYSQL, 'Preference wins', seed: false);
    expect($database->driver)->toBe(DatabaseDriver::SQLITE)->and(is_file($database->path))->toBeTrue();
});

it('persists an independently selected operational driver when creating the tenant record', function () {
    $dto = new App\DTO\CreateTenantDTO('New tenant', 'new.localhost', 'admin@new.test', 'password123', planId: $this->tenant->currentPlan()->id, primaryDriver: 'sqlite', operationalDriver: 'mysql');
    $tenant = app(App\Actions\Tenants\CreateTenant::class)->handle($dto);
    expect($tenant->operational_database_driver)->toBe(DatabaseDriver::MYSQL);
});
