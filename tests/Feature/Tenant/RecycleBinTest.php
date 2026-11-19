<?php

declare(strict_types=1);

use App\Exceptions\StaleRecordException;
use App\Models\Operational\Material;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\RecycleBin;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('recycle.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->admin = create_tenant_user('admin@recycle.test');
    $this->admin->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->admin, $this->database);
    app(TenantContext::class)->setTenant($this->tenant);
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    app(TenantConnectionManager::class)->initialize($this->database);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    $this->actingAs($this->admin, 'tenant');
});

it('lists only matching archived records and restores with audit and version events', function () {
    Material::create(['name' => 'Active']);
    $record = Material::create(['name' => 'Recover me', 'is_active' => false]);
    $record->delete();
    $bin = app(RecycleBin::class);
    expect($bin->records($this->admin, 'materials', 'Recover')->total())->toBe(1)
        ->and($bin->records($this->admin, 'materials', 'Active')->total())->toBe(0);
    $bin->restore($this->admin, 'materials', $record->id, (int) $record->version);
    expect($record->fresh()->trashed())->toBeFalse()
        ->and($record->fresh()->is_active)->toBeFalse()
        ->and((int) $record->fresh()->version)->toBe((int) $record->version + 1);
    expect(App\Models\Primary\ActivityLog::where('actionable_id', $record->id)->where('action_type', 'restored')->exists())->toBeTrue();
});

it('rejects stale restores and missing active dependencies', function () {
    $parent = Material::create(['name' => 'Parent']);
    $child = Material::create(['name' => 'Child', 'parent_id' => $parent->id]);
    $child->delete();
    $parent->delete();
    $bin = app(RecycleBin::class);
    expect(fn () => $bin->restore($this->admin, 'materials', $child->id, 999))->toThrow(StaleRecordException::class);
    expect(fn () => $bin->restore($this->admin, 'materials', $child->id, (int) $child->version))->toThrow(ValidationException::class);
    $bin->restore($this->admin, 'materials', $parent->id, (int) $parent->version);
    $bin->restore($this->admin, 'materials', $child->id, (int) $child->version);
    expect($child->fresh()->trashed())->toBeFalse();
});

it('restores reference data and rejects immutable resource restores', function () {
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $unit->delete();
    app(RecycleBin::class)->restore($this->admin, 'units', $unit->id, (int) $unit->version);
    expect($unit->fresh()->trashed())->toBeFalse();
    foreach (['recipes', 'production', 'budgets', 'documents'] as $resource) {
        expect(fn () => app(RecycleBin::class)->restore($this->admin, $resource, $unit->id, 1))->toThrow(ValidationException::class);
    }
});

it('denies non admins even with every assignable permission and denies revoked database access', function () {
    $employee = create_tenant_user('employee@recycle.test');
    $employee->permissions()->sync(Permission::pluck('id')->all());
    grant_operational_database_access($employee, $this->database);
    expect(fn () => app(RecycleBin::class)->records($employee, 'materials', ''))->toThrow(AuthorizationException::class);
    $this->admin->databases()->delete();
    expect(fn () => app(RecycleBin::class)->records($this->admin, 'materials', ''))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    grant_operational_database_access($this->admin, $this->database);
    $this->admin->roles()->detach();
    expect(fn () => app(RecycleBin::class)->records($this->admin, 'materials', ''))->toThrow(AuthorizationException::class);
});

it('renders the admin screen with module filters and restore controls', function () {
    $record = Material::create(['name' => 'Archived screen record']);
    $record->delete();
    $this->get('http://recycle.localhost/recycle-bin')->assertOk()->assertSee('Archived screen record')->assertSee('Restore');
});

it('protects HTTP restoration and validates its submitted version', function () {
    $record = Material::create(['name' => 'HTTP restore']);
    $record->delete();
    $url = 'http://recycle.localhost/recycle-bin/materials/'.$record->id.'/restore';
    $this->post($url, [])->assertSessionHasErrors('version');
    $this->post($url, ['version' => $record->version])->assertRedirect()->assertSessionHas('status', __('recycle.restored'));
    $this->post($url, ['version' => $record->version])->assertNotFound();
    $employee = create_tenant_user('http-employee@recycle.test');
    $employee->permissions()->sync(Permission::pluck('id')->all());
    grant_operational_database_access($employee, $this->database);
    $this->actingAs($employee, 'tenant');
    $this->get('http://recycle.localhost/recycle-bin')->assertForbidden();
    $this->post($url, ['version' => 1])->assertForbidden();
});

it('restores inventory and financial cards and checks assignment dependencies', function () {
    $material = Material::create(['name' => 'Material']);
    $type = App\Models\Operational\AccountType::create(['name' => 'Cost']);
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $inventory = App\Models\Operational\Inventory::create(['name' => 'Warehouse']);
    $cashier = App\Models\Operational\Cashier::create(['name' => 'Cash', 'currency_id' => $currency->id]);
    $account = App\Models\Operational\Account::create(['material_id' => $material->id, 'account_type_id' => $type->id]);
    $assignment = App\Models\Operational\StockBalance::create(['material_id' => $material->id, 'inventory_id' => $inventory->id, 'quantity' => '0']);
    $bin = app(RecycleBin::class);
    foreach (['inventories' => $inventory, 'cashiers' => $cashier, 'accounts' => $account, 'assignments' => $assignment] as $resource => $record) {
        $record->delete();
        $bin->restore($this->admin, $resource, $record->id, (int) $record->version);
        expect($record->fresh()->trashed())->toBeFalse();
    }
});
