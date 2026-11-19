<?php

declare(strict_types=1);

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerType;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Finance\TradeDocumentService;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('kinds.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->admin = create_tenant_user('admin@kinds.test');
    $this->admin->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->admin, $this->database);
    $this->openContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
    ($this->openContext)();
    $currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $inventory = Inventory::create(['name' => 'Main', 'is_active' => true]);
    $partner = Partner::create(['name' => 'Partner', 'code' => 'P', 'is_active' => true]);
    foreach (['CUSTOMER', 'VENDOR'] as $code) {
        $partner->types()->attach(PartnerType::create(['name' => $code, 'code' => $code]), ['id' => (string) Str::ulid()]);
    }
    $material = Material::create(['name' => 'Steel', 'is_active' => true]);
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    MaterialUnit::create(['material_id' => $material->id, 'unit_id' => $unit->id, 'default_unit_id' => $unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    $this->payload = fn (string $kind): array => [
        'kind' => $kind, 'partner_id' => $partner->id, 'inventory_id' => $inventory->id, 'currency_id' => $currency->id,
        'reference' => 'Kind-'.$kind, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $material->id, 'unit_id' => $unit->id, 'quantity' => '1', 'unit_price' => '2']],
    ];
    $this->documents = [];
    foreach (['sale', 'purchase'] as $kind) {
        $this->documents[$kind] = app(TradeDocumentService::class)->create($this->admin, ($this->payload)($kind));
    }
    $this->actor = create_tenant_user('operator@kinds.test');
    grant_operational_database_access($this->actor, $this->database);
    $this->actingAs($this->actor, 'tenant');
    $this->base = 'http://kinds.localhost';
});

it('filters seeded trade roles across lists searches forms and direct record access', function (string $role, string $allowed, string $denied) {
    $this->actor->roles()->attach(Role::where('name', $role)->sole());
    $this->get($this->base.'/documents')->assertOk()->assertSee('Kind-'.$allowed)->assertDontSee('Kind-'.$denied);
    $this->get($this->base.'/documents?kind='.$denied)->assertOk()->assertDontSee('Kind-'.$denied);
    $this->get($this->base.'/documents/create')->assertOk()->assertViewHas('kind', $allowed)->assertViewHas('documentKinds', [$allowed]);
    $this->get($this->base.'/documents/create?kind='.$denied)->assertForbidden();
    $this->get($this->base.'/documents/'.$this->documents[$allowed]->id)->assertOk();
    $this->get($this->base.'/documents/'.$this->documents[$denied]->id)->assertForbidden();
    $this->get($this->base.'/documents/'.$this->documents[$denied]->id.'/edit?kind='.$allowed)->assertForbidden();
    $this->get($this->base.'/dashboard/search?search=Kind-')->assertOk()->assertSee('Kind-'.$allowed)->assertDontSee('Kind-'.$denied);
    $this->post($this->base.'/documents', ($this->payload)($denied))->assertForbidden();
    ($this->openContext)();
    expect(TradeDocument::count())->toBe(2);
})->with([['sales', 'sale', 'purchase'], ['purchases', 'purchase', 'sale']]);

it('rejects every wrong-kind action for direct callers and HTTP even with a kind wildcard', function () {
    $this->actor->permissions()->attach(Permission::where('name', 'documents.sale.*')->sole());
    $service = app(TradeDocumentService::class);
    foreach (['update', 'delete', 'save', 'check', 'audit', 'pay', 'return', 'refund', 'apply-credit', 'correct'] as $operation) {
        ($this->openContext)();
        expect(fn () => $service->mutate($this->actor, $operation, $this->documents['purchase']->id, []))->toThrow(AuthorizationException::class);
    }
    foreach (['save', 'check', 'audit', 'pay', 'return', 'refund', 'apply-credit', 'correct'] as $operation) {
        $this->post($this->base.'/documents/'.$this->documents['purchase']->id.'/'.$operation)->assertForbidden();
    }
    $this->put($this->base.'/documents/'.$this->documents['purchase']->id, ($this->payload)('sale') + ['version' => 1])->assertForbidden();
    $this->delete($this->base.'/documents/'.$this->documents['purchase']->id)->assertForbidden();
    ($this->openContext)();
    expect($this->documents['purchase']->fresh()->kind)->toBe('purchase')->and(TradeDocument::count())->toBe(2);
});

it('scopes export independently of viewing and supports direct kind grants', function () {
    $this->actor->permissions()->attach(Permission::where('name', 'documents.sale.export')->sole());
    $response = $this->get($this->base.'/documents/export')->assertOk();
    expect($response->streamedContent())->toContain('Kind-sale')->not->toContain('Kind-purchase');
    $this->get($this->base.'/documents')->assertForbidden();
    $this->get($this->base.'/documents/'.$this->documents['sale']->id)->assertForbidden();
});

it('keeps implications inside their document kind and does not combine unrelated operations', function () {
    $this->actor->permissions()->attach(Permission::whereIn('name', ['documents.sale.update', 'documents.purchase.create'])->pluck('id'));
    $gate = Gate::forUser($this->actor->fresh());
    expect($gate->allows('documents.update'))->toBeTrue()
        ->and($gate->allows('documents.sale.view'))->toBeTrue()
        ->and($gate->allows('documents.purchase.view'))->toBeTrue()
        ->and($gate->allows('documents.purchase.update'))->toBeFalse()
        ->and($gate->allows('documents.sale.create'))->toBeFalse();
    expect(fn () => app(TradeDocumentService::class)->mutate($this->actor, 'update', $this->documents['purchase']->id,
        ($this->payload)('sale') + ['version' => 1]))->toThrow(AuthorizationException::class);
});

it('upgrades old seeded trade grants repeatably while retaining custom grants and memberships', function () {
    $role = Role::where('name', 'sales')->sole();
    $role->permissions()->attach(Permission::whereIn('name', ['documents.view', 'documents.create', 'documents.update', 'documents.save', 'units.export'])->pluck('id'));
    $this->actor->roles()->attach($role);
    $this->seed(RbacSeeder::class);
    $this->seed(RbacSeeder::class);
    $actor = $this->actor->fresh();
    expect($actor->hasRole('sales'))->toBeTrue()->and($actor->hasPermission('units.export'))->toBeTrue()
        ->and($actor->hasPermission('documents.sale.save'))->toBeTrue()->and($actor->hasPermission('documents.purchase.view'))->toBeFalse();
});

it('combines explicit role grants and keeps shared document grants available for both kinds', function () {
    $this->actor->roles()->attach(fixture_role('retail-clerk', ['documents.sale.view']));
    $this->get($this->base.'/documents')->assertOk()->assertSee('Kind-sale')->assertDontSee('Kind-purchase');
    ($this->openContext)();
    $this->actor->roles()->attach(fixture_role('buying-clerk', ['documents.purchase.view']));
    $this->get($this->base.'/documents')->assertOk()->assertSee('Kind-sale')->assertSee('Kind-purchase');
    ($this->openContext)();
    $this->actor->roles()->detach();
    $this->actor->permissions()->attach(Permission::where('name', 'documents.view')->sole());
    $this->get($this->base.'/documents')->assertOk()->assertSee('Kind-sale')->assertSee('Kind-purchase');
});

it('filters linked partner document history by the same kind permission', function () {
    $this->actor->permissions()->attach(Permission::whereIn('name', ['partners.view', 'partner-finance.view', 'documents.sale.view'])->pluck('id'));
    $history = app(App\Services\Partners\PartnerFinanceService::class)->show($this->actor, $this->documents['sale']->partner_id, []);
    expect($history['documents']->pluck('kind')->all())->toBe(['sale']);
});
