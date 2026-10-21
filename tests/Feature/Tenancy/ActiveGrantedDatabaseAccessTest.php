<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\TenantDatabase;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->database = create_operational_database($this->tenant);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
});

it('requires both active status and an explicit grant in the user access check', function (DatabaseStatus $status, bool $granted) {
    $this->database->update(['status' => $status]);
    if ($granted) {
        grant_operational_database_access($this->user, $this->database);
    }

    expect($this->user->canAccessDatabase($this->database))
        ->toBe($status === DatabaseStatus::ACTIVE && $granted);
})->with(DatabaseStatus::cases())->with([true, false]);

it('checks current registry status even when the caller holds an older active model', function () {
    grant_operational_database_access($this->user, $this->database);
    expect($this->user->canAccessDatabase($this->database))->toBeTrue();

    TenantDatabase::whereKey($this->database->id)->update(['status' => DatabaseStatus::SUSPENDED]);
    expect($this->database->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($this->user->canAccessDatabase($this->database))->toBeFalse();

    TenantDatabase::whereKey($this->database->id)->update(['status' => DatabaseStatus::ACTIVE]);
    expect($this->user->canAccessDatabase($this->database))->toBeTrue();

    $this->database->delete();
    expect($this->user->canAccessDatabase($this->database))->toBeFalse();
});

it('rejects primary databases even with an explicit grant', function () {
    $primary = $this->tenant->primaryDatabase();
    grant_operational_database_access($this->user, $primary);
    expect($this->user->canAccessDatabase($primary))->toBeFalse();
});

it('removes access on the next request when a selected granted database becomes inactive', function (DatabaseStatus $status) {
    grant_operational_database_access($this->user, $this->database);
    $this->actingAs($this->user, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $this->database->id])
        ->assertRedirect();

    $this->database->update(['status' => $status]);
    $probe = tenancy_probe_route([
        'web', 'tenant-host', 'tenant-identify', 'tenant-primary-database',
        'require-operational-database', 'open-operational-database',
    ]);
    $this->get('http://acme.localhost'.$probe)->assertStatus(409)
        ->assertSessionMissing(RequireOperationalDatabase::SESSION_KEY);

    $this->get('http://acme.localhost/databases')->assertOk()
        ->assertViewHas('operationalDatabases', fn ($databases) => ! $databases->contains('id', $this->database->id));
    $this->post('http://acme.localhost/databases/select', ['database' => $this->database->id])
        ->assertNotFound();
})->with([
    DatabaseStatus::PROVISIONING, DatabaseStatus::SUSPENDED,
    DatabaseStatus::FAILED, DatabaseStatus::DELETING,
]);
