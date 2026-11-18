<?php

declare(strict_types=1);

use App\Actions\Inventory\AssignInventoryMaterial;
use App\Actions\Inventory\PostStockMovement;
use App\Actions\ReferenceData\ArchiveReferenceRecord;
use App\Enums\ReferenceResource;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Materials\MaterialStatistics;
use App\Services\Reporting\CatalogueExport;
use App\Services\Tenancy\ArchivedDataAccess;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('archives.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->admin = create_tenant_user('admin@archives.test');
    $this->admin->roles()->attach(Role::where('name', 'admin')->sole());
    $this->employee = create_tenant_user('employee@archives.test');
    // Even every direct and resource wildcard grant cannot delegate archive access.
    $this->employee->permissions()->sync(Permission::pluck('id')->all());
    foreach ([$this->admin, $this->employee] as $user) {
        grant_operational_database_access($user, $this->database);
    }
    app(TenantContext::class)->setTenant($this->tenant);
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    app(TenantConnectionManager::class)->initialize($this->database);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    $this->actingAs($this->admin, 'tenant');
    $this->inventory = Inventory::create(['name' => 'Active warehouse', 'is_active' => true]);
    $this->material = Material::create(['name' => 'Active material']);
    $this->unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $this->unit->id,
        'default_unit_id' => $this->unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
});

it('reserves archived data access for active admins regardless of direct grants', function () {
    $this->employee->permissions()->attach(Permission::create(['name' => 'access-archived-data']));
    expect(Gate::forUser($this->employee)->allows('access-archived-data'))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('access-archived-data'))->toBeTrue();
    $archived = Material::create(['name' => 'Deleted material']);
    $archived->delete();
    $access = app(ArchivedDataAccess::class);
    expect($access->query($this->employee, Material::class)->whereKey($archived->id)->exists())->toBeFalse()
        ->and($access->query($this->admin, Material::class)->whereKey($archived->id)->exists())->toBeTrue();
    $this->admin->roles()->detach();
    expect($access->query($this->admin, Material::class)->whereKey($archived->id)->exists())->toBeFalse();
});

it('excludes archived report choices and rejects crafted archived report and export identifiers', function () {
    $archived = Material::create(['name' => 'Archived choice']);
    $archived->delete();
    $statistics = app(MaterialStatistics::class);
    expect($statistics->index($this->employee, [])['materials']->has($archived->id))->toBeFalse()
        ->and($statistics->index($this->admin, [])['materials']->has($archived->id))->toBeTrue();
    foreach (['index', 'export'] as $method) {
        expect(fn () => $statistics->$method($this->employee, ['material_id' => $archived->id]))
            ->toThrow(ModelNotFoundException::class);
    }
    expect($statistics->index($this->employee, ['material_id' => $this->material->id])['material']->id)->toBe($this->material->id);
    $this->inventory->delete();
    expect(fn () => app(CatalogueExport::class)->balances($this->employee, $this->inventory->id, []))
        ->toThrow(ModelNotFoundException::class);
    expect(app(CatalogueExport::class)->balances($this->admin, $this->inventory->id, [])->getStatusCode())->toBe(200);
});

it('prevents implicit stock restoration while allowing admin restoration', function () {
    $balance = StockBalance::create(['inventory_id' => $this->inventory->id, 'material_id' => $this->material->id, 'quantity' => '0']);
    $balance->delete();
    expect(fn () => app(AssignInventoryMaterial::class)->handle($this->employee, $this->inventory->id, $this->material->id))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(PostStockMovement::class)->handle($this->employee, [
        'kind' => 'receipt', 'inventory_id' => $this->inventory->id, 'material_id' => $this->material->id,
        'unit_id' => $this->unit->id, 'quantity' => '1', 'reason' => 'Attempted restoration', 'request_key' => (string) Str::ulid(),
    ]))->toThrow(AuthorizationException::class);
    expect($balance->fresh()->trashed())->toBeTrue()->and(StockMovement::count())->toBe(0);
    app(AssignInventoryMaterial::class)->handle($this->admin, $this->inventory->id, $this->material->id);
    expect($balance->fresh()->trashed())->toBeFalse();
});

it('keeps delegated deletion of active records available', function () {
    $unit = Unit::create(['name' => 'Unused unit', 'code' => 'UNUSED']);
    app(ArchiveReferenceRecord::class)->handle($this->employee, ReferenceResource::UNITS, $unit->id, $unit->version);
    expect($unit->fresh()->trashed())->toBeTrue();
});

it('enforces archive access on HTTP report requests as well as service calls', function () {
    $material = Material::create(['name' => 'Private archived material']);
    $material->delete();
    $url = 'http://archives.localhost/material-statistics?material_id='.$material->id;
    $this->actingAs($this->employee, 'tenant')->getJson($url)->assertNotFound();
    $this->actingAs($this->admin, 'tenant')->get($url)->assertOk()->assertSee('Private archived material');
});

it('blocks copying archived rows for non admins without partially writing the destination', function () {
    $material = Material::create(['name' => 'Archived copy row']);
    $material->delete();
    $target = create_operational_database($this->tenant, ['is_default' => false]);
    $target->update(['status' => App\Enums\DatabaseStatus::PROVISIONING]);
    $copy = app(App\Services\Database\OperationalDatabaseCopy::class);
    expect(fn () => $copy->copy($this->database, $target, ['materials'], $this->employee))
        ->toThrow(AuthorizationException::class);
    expect(Material::withTrashed()->count())->toBe(0);
    $copy->copy($this->database, $target, ['materials'], $this->admin);
    expect(Material::withTrashed()->whereKey($material->id)->sole()->trashed())->toBeTrue()
        ->and(config('database.connections.copy_source'))->toBeNull();
});

it('limits archived currency choices and rate configuration to admins', function () {
    $currency = App\Models\Operational\Currency::create(['name' => 'Archived currency', 'code' => 'OLD', 'rate_to_default' => '1']);
    $currency->delete();
    $partner = App\Models\Operational\Partner::create(['name' => 'Partner', 'code' => 'PARTNER', 'is_active' => true]);
    $service = app(App\Services\Partners\PartnerFinanceService::class);
    expect($service->show($this->employee, $partner->id, [])['currencies']->has($currency->id))->toBeFalse()
        ->and($service->show($this->admin, $partner->id, [])['currencies']->has($currency->id))->toBeTrue();
    expect(fn () => $service->show($this->employee, $partner->id, ['currency_id' => $currency->id]))
        ->toThrow(ModelNotFoundException::class);
    $accounting = app(App\Services\Accounting\AccountingService::class);
    expect(fn () => $accounting->budgetForm($this->employee))->toThrow(AuthorizationException::class);
    expect($accounting->budgetForm($this->admin)['currencies']->contains('id', $currency->id))->toBeTrue();
});
