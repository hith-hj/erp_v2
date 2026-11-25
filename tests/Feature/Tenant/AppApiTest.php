<?php

declare(strict_types=1);

use App\Enums\AppChannel;
use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerType;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Plans\PlanResolver;
use App\Services\Plans\SubscriptionManager;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('apps.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->tenant->promoteDefaultOperationalDatabase($this->database);
    $this->tenant->currentSubscription()->update(['feature_overrides_json' => array_fill_keys(AppChannel::featureKeys(), true)]);
    app(PlanResolver::class)->forget($this->tenant);
    app(TenantContext::class)->setTenant($this->tenant);
    app(TenantConnectionManager::class)->initialize($this->database);
    $this->admin = create_tenant_user('admin@apps.test', ['password' => 'example-password']);
    $this->admin->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->admin, $this->database);
    $this->customerUser = create_tenant_user('customer@apps.test', ['password' => 'example-password']);
    grant_operational_database_access($this->customerUser, $this->database);
    $this->customer = Partner::create(['name' => 'Buyer', 'code' => 'B', 'is_active' => true]);
    $type = PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $this->customer->types()->attach($type, ['id' => (string) Str::ulid()]);
    DB::connection('primary')->table('customer_app_accounts')->insert([
        'user_id' => $this->customerUser->id, 'database_id' => $this->database->id, 'partner_id' => $this->customer->id,
    ]);
    $this->inventory = Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    $this->currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $this->inventory->forceFill(['default_slot' => 1])->save();
    $this->currency->forceFill(['default_slot' => 1])->save();
    $this->material = Material::create(['name' => 'Steel']);
    $this->unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $this->mapping = MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $this->unit->id,
        'default_unit_id' => $this->unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    $this->priceCard = App\Models\Operational\MaterialPriceCard::create(['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'currency_id' => $this->currency->id, 'name' => 'Retail', 'price' => '4.25', 'is_active' => true]);
});

it('verifies only the canonical enabled app URL and shows dashboard setup codes', function () {
    $verify = 'http://'.central_host().'/api/v1/app-setup/verify';
    $url = 'https://apps.localhost/api/v1/sales';
    $this->postJson($verify, ['url' => $url, 'app' => 'sales'])
        ->assertOk()->assertJsonPath('api_base_url', $url);
    $this->postJson($verify, ['url' => $url, 'app' => 'admin'])->assertNotFound();
    $this->postJson($verify, ['url' => $url.'?extra=1', 'app' => 'sales'])->assertNotFound();
    $this->actingAs($this->admin, 'tenant')->get('http://apps.localhost/dashboard')->assertOk()
        ->assertSee('data-app-setup-qr="'.$url.'"', false);

    $this->tenant->currentSubscription()->update(['feature_overrides_json' => ['apps.sales' => false]]);
    app(PlanResolver::class)->forget($this->tenant);
    $this->postJson($verify, ['url' => $url, 'app' => 'sales'])->assertNotFound();
    $this->get('http://apps.localhost/dashboard')->assertOk()->assertDontSee($url);
});

it('isolates app tokens, forces sale kind and limits sales and customer reads to their own drafts', function () {
    $base = 'http://apps.localhost/api/v1/';
    $login = fn (string $app, $user) => $this->postJson($base.$app.'/session', [
        'email' => $user->email, 'password' => 'example-password',
    ])->assertCreated()->json('access_token');
    $salesToken = $login('sales', $this->admin);
    $customerToken = $login('customers', $this->customerUser);
    $adminToken = $login('admin', $this->admin);
    $payload = [
        'kind' => 'purchase', 'created_by_user_id' => $this->admin->id,
        'partner_id' => $this->customer->id, 'inventory_id' => $this->inventory->id,
        'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '2', 'unit_price' => '3']],
    ];
    $sale = $this->postJson($base.'sales/documents', $payload, ['Authorization' => 'Bearer '.$salesToken])
        ->assertCreated()->assertJsonPath('data.kind', 'sale')->assertJsonPath('data.status', 'draft')->json('data.id');
    $payload['request_key'] = (string) Str::ulid();
    $payload['partner_id'] = (string) Str::ulid();
    $buyer = $this->postJson($base.'customers/documents', $payload, ['Authorization' => 'Bearer '.$customerToken])
        ->assertCreated()->assertJsonPath('data.kind', 'sale')->assertJsonPath('data.partner_id', $this->customer->id)
        ->assertJsonMissingPath('data.lines.0.unit_price')
        ->assertJsonPath('data.created_by_user_id', $this->customerUser->id)->json('data.id');
    $this->getJson($base.'sales/documents/'.$buyer, ['Authorization' => 'Bearer '.$salesToken])->assertNotFound();
    $this->getJson($base.'customers/documents/'.$sale, ['Authorization' => 'Bearer '.$customerToken])->assertNotFound();
    $this->getJson($base.'admin/documents/'.$buyer, ['Authorization' => 'Bearer '.$salesToken])->assertUnauthorized();
    $this->getJson($base.'admin/documents/'.$buyer, ['Authorization' => 'Bearer '.$adminToken])->assertOk();
    $this->getJson($base.'admin/catalogue/materials/'.$this->material->id, ['Authorization' => 'Bearer '.$adminToken])
        ->assertOk()->assertJsonPath('data.name', 'Steel');
    $this->getJson($base.'admin/materials/'.$this->material->id.'/distribution', ['Authorization' => 'Bearer '.$adminToken])
        ->assertOk()->assertJsonPath('unit', 'PC');
    $this->getJson($base.'admin/reports/accounting', ['Authorization' => 'Bearer '.$adminToken])->assertOk();
    $this->getJson($base.'admin/reports/cash-ledger', ['Authorization' => 'Bearer '.$adminToken])->assertOk();
    $this->deleteJson($base.'sales/session', headers: ['Authorization' => 'Bearer '.$salesToken])->assertNoContent();
    $this->getJson($base.'sales/documents', ['Authorization' => 'Bearer '.$salesToken])->assertUnauthorized();

    app(SubscriptionManager::class)->extendFeature($this->tenant, 'apps.customers');
    $operator = create_central_user();
    $this->actingAs($operator, 'central')->patch('http://'.central_host().'/tenants/'.$this->tenant->id.'/app-features', [
        'app_features' => ['customers' => '0'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson($base.'customers/documents', ['Authorization' => 'Bearer '.$customerToken])->assertForbidden();
    $this->getJson($base.'admin/documents', ['Authorization' => 'Bearer '.$adminToken])->assertOk();

    $other = create_tenant_with_domain('other-apps.localhost');
    create_tenant_primary_database($other);
    $other->currentSubscription()->update(['feature_overrides_json' => ['apps.admin' => true]]);
    $this->getJson('http://other-apps.localhost/api/v1/admin/documents', ['Authorization' => 'Bearer '.$adminToken])
        ->assertUnauthorized();
});

it('lets a tenant administrator manage the customer link for the selected database', function () {
    $profile = 'http://apps.localhost/users/'.$this->customerUser->id;
    $link = $profile.'/customer-app';
    $this->actingAs($this->admin, 'tenant')->get($link)->assertOk()->assertSee('Buyer');
    $this->put($link, ['partner_id' => null])->assertRedirect($profile)->assertSessionHasNoErrors();

    $session = 'http://apps.localhost/api/v1/customers/session';
    $credentials = ['email' => $this->customerUser->email, 'password' => 'example-password'];
    $this->postJson($session, $credentials)->assertForbidden();
    $this->put($link, ['partner_id' => $this->customer->id])->assertRedirect($profile)->assertSessionHasNoErrors();
    $this->postJson($session, $credentials)->assertCreated();
});

it('delegates price card management separately from material viewing', function () {
    $staff = create_tenant_user('pricing@apps.test');
    grant_operational_database_access($staff, $this->database);
    $role = Role::create(['name' => 'pricing-staff']);
    $staff->roles()->attach($role);
    $role->permissions()->attach(Permission::where('name', 'materials.view')->sole());
    $prices = 'http://apps.localhost/materials/'.$this->material->id.'/price-cards';
    $this->actingAs($staff, 'tenant')->get($prices)->assertForbidden();
    $role->permissions()->attach(Permission::where('name', 'material-prices.view')->sole());
    $staff->unsetRelations();
    $this->get($prices)->assertOk()->assertSee('Retail');
    $payload = ['currency_id' => $this->currency->id, 'unit_id' => $this->unit->id, 'name' => 'Wholesale', 'price' => '6', 'is_active' => true];
    $this->post($prices, $payload)->assertForbidden();
    $role->permissions()->attach(Permission::where('name', 'material-prices.create')->sole());
    $staff->unsetRelations();
    $this->post($prices, $payload)->assertRedirect($prices)->assertSessionHasNoErrors();
});

it('exposes an unpriced customer catalogue and blocks posting until administration prices the request', function () {
    $box = Unit::create(['name' => 'Box', 'code' => 'BX']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $box->id, 'default_unit_id' => $this->unit->id, 'rate_to_default' => '10']);
    $api = 'http://apps.localhost/api/v1/customers';
    $token = $this->postJson($api.'/session', ['email' => $this->customerUser->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $auth = ['Authorization' => 'Bearer '.$token];
    $this->getJson($api.'/catalogue', $auth)->assertOk()->assertJsonCount(2, 'products.data.0.units')
        ->assertJsonMissingPath('products.data.0.units.0.unit_price')->assertJsonMissingPath('defaults.currency');
    $payload = ['request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'unit_id' => $box->id, 'quantity' => '2', 'unit_price' => '99']]];
    $id = $this->postJson($api.'/documents', $payload, $auth)->assertCreated()->assertJsonMissingPath('data.total')
        ->assertJsonMissingPath('data.lines.0.unit_price')->json('data.id');
    $this->postJson($api.'/documents', $payload, $auth)->assertCreated()->assertJsonPath('data.id', $id);
    $this->getJson($api.'/documents/'.$id, $auth)->assertOk()->assertJsonMissingPath('data.lines.0.total');
    $this->getJson($api.'/documents', $auth)->assertOk()->assertJsonMissingPath('data.0.total');
    app(TenantContext::class)->setTenant($this->tenant);
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    app(TenantConnectionManager::class)->initialize($this->database);
    app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    $request = App\Models\Operational\TradeDocument::findOrFail($id);
    expect((bool) $request->requires_pricing)->toBeTrue();
    expect(fn () => app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->admin, $id, (int) $request->version))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    $trade = app(App\Services\Finance\TradeDocumentService::class);
    expect($trade->form($this->admin, $id, [])['lines'][0]['unit_price'])->toBe('');
    $priced = $trade->create($this->admin, ['kind' => 'sale', 'partner_id' => $this->customer->id, 'inventory_id' => $this->inventory->id,
        'currency_id' => $this->currency->id, 'version' => $request->version, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $box->id, 'quantity' => '2', 'unit_price' => '25']]], $id);
    expect((bool) $priced->requires_pricing)->toBeFalse()->and($priced->total)->toBe('50.00000000');
    $this->getJson($api.'/documents/'.$id, $auth)->assertOk()->assertJsonMissingPath('data.total')->assertJsonMissingPath('data.lines.0.unit_price');
});
