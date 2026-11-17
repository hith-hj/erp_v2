<?php

declare(strict_types=1);

use App\Models\Operational\Account;
use App\Models\Operational\AccountType;
use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\Partner;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Reporting\CatalogueExport;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('export.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    Tests\Support\Wave7Driver::configure($this);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->user, $this->database);
    $this->actingAs($this->user, 'tenant');
    $this->openContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
    ($this->openContext)();
    $this->base = 'http://export.localhost';
    $this->material = Material::create(['name' => 'Exported steel', 'description' => 'Special description']);
    $this->currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1.12345678']);
    Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    Cashier::create(['name' => 'Safe', 'currency_id' => $this->currency->id, 'is_active' => true]);
    Account::create(['material_id' => $this->material->id, 'account_type_id' => AccountType::create(['name' => 'Labor'])->id, 'is_active' => true]);
    Unit::create(['name' => 'Piece', 'code' => 'PC']);
    Partner::create(['name' => 'Supplier', 'code' => 'SUP', 'is_active' => true]);
});

afterEach(function () {
    Tests\Support\Wave7Driver::cleanup($this);
});

it('serves every allowlisted catalogue through a separately protected csv route', function (string $resource) {
    $response = $this->get($this->base.'/'.$resource.'/export')->assertOk()->assertDownload($resource.'.csv');
    expect($response->streamedContent())->toStartWith("\xEF\xBB\xBFID,Name")
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
})->with(CatalogueExport::RESOURCES);

it('exports all matches beyond pagination with exact values and safe spreadsheet cells', function () {
    for ($i = 0; $i < 260; $i++) {
        Material::create(['name' => 'Bulk '.$i]);
    }
    Material::create(['name' => ' =HYPERLINK("https://example.invalid")']);
    $archived = Material::create(['name' => 'Archived record']);
    $archived->delete();
    $response = $this->get($this->base.'/materials/export')->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('Bulk 259', "' =HYPERLINK")->not->toContain('Archived record');
    expect($this->get($this->base.'/materials/export?search=Special')->streamedContent())->toContain('Exported steel')->not->toContain('Bulk 0');
    expect($this->get($this->base.'/currencies/export')->streamedContent())->toContain('1.12345678');
});

it('exports partner contact details and filters classifications without exposing other roles', function () {
    $supplier = Partner::where('code', 'SUP')->sole();
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $supplier->types()->attach($type, ['id' => (string) Illuminate\Support\Str::ulid()]);
    $supplier->details()->create(['email' => 'supplier@example.test', 'notes' => '+SUM(1,2)']);
    Partner::create(['name' => 'Unrelated customer', 'code' => 'CUS', 'is_active' => true]);
    $csv = $this->get($this->base.'/partners/export?type='.$type->id)->assertOk()->streamedContent();
    expect($csv)->toContain('supplier@example.test', "'+SUM")->not->toContain('Unrelated customer');
});

it('does not let view or unrelated exports authorize an export and enforces direct calls', function () {
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::whereIn('name', ['materials.view', 'units.export'])->pluck('id'));
    $this->user->unsetRelations();
    $this->get($this->base.'/materials/export')->assertForbidden();
    ($this->openContext)();
    expect(fn () => app(CatalogueExport::class)->download($this->user, 'materials', []))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->user->permissions()->attach(Permission::where('name', 'materials.export')->sole());
    $this->user->unsetRelations();
    $this->get($this->base.'/materials/export')->assertOk();
    $this->get($this->base.'/materials')->assertOk()->assertSee('Export CSV')->assertDontSee('New material');
    ($this->openContext)();
    App\Models\Primary\UserDatabaseAccess::where('user_id', $this->user->id)->delete();
    expect(fn () => app(CatalogueExport::class)->download($this->user, 'materials', []))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('never includes financial balances in metadata exports', function () {
    $csv = $this->get($this->base.'/cashiers/export')->assertOk()->streamedContent();
    expect($csv)->toContain('Safe', 'USD')->not->toContain('Balance');
});

it('exports inventory balances only with both quantity viewing and export rights', function () {
    $inventory = Inventory::where('name', 'Warehouse')->sole();
    App\Models\Operational\StockBalance::create(['inventory_id' => $inventory->id, 'material_id' => $this->material->id, 'quantity' => '12345678901234.12345678']);
    $url = $this->base.'/inventories/'.$inventory->id.'/export';
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'inventories.export')->sole());
    $this->user->unsetRelations();
    $this->get($url)->assertForbidden();
    ($this->openContext)();
    $this->user->permissions()->attach(Permission::where('name', 'inventories.view')->sole());
    $this->user->unsetRelations();
    $csv = $this->get($url)->assertOk()->assertDownload('inventory-balances.csv')->streamedContent();
    expect($csv)->toContain('12345678901234.12345678', 'Warehouse', 'Exported steel');
});

it('keeps user exports admin only even when an employee holds the export permission', function () {
    $employee = create_tenant_user('employee@example.test');
    $employee->permissions()->attach(Permission::where('name', 'users.export')->sole());
    $this->actingAs($employee, 'tenant')->get($this->base.'/users/export')->assertForbidden();
    ($this->openContext)();
    expect(fn () => app(App\Services\Reporting\UserCatalogueExport::class)->download($employee, []))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->actingAs($this->user, 'tenant');
    $csv = $this->get($this->base.'/users/export?search=employee')->assertOk()->assertDownload('users.csv')->streamedContent();
    expect($csv)->toContain('employee@example.test')->not->toContain($this->user->email, $employee->password, 'remember_token');
});

it('renders the new password and export controls with Arabic reading direction', function () {
    $this->withSession(['locale' => 'ar'])->get($this->base.'/profile')->assertOk()
        ->assertSee('dir="rtl"', false)->assertSee('تغيير كلمة المرور')->assertSee('كلمة المرور الحالية');
    $this->get($this->base.'/materials')->assertOk()->assertSee('تصدير CSV')->assertSee('طباعة الصفحة الحالية');
});
