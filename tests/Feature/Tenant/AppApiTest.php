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
    $this->openInboxContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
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

it('isolates app tokens, forces sale kind and posts sales directly and isolates customer requests', function () {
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
    ($this->openInboxContext)();
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, [
        'kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '5', 'reason' => 'Opening', 'request_key' => (string) Str::ulid(),
    ]);
    $sale = $this->postJson($base.'sales/documents', $payload, ['Authorization' => 'Bearer '.$salesToken])
        ->assertCreated()->assertJsonPath('data.kind', 'sale')->assertJsonPath('data.status', 'saved')->assertJsonPath('data.source', 'sales-app')->json('data.id');
    $payload['request_key'] = (string) Str::ulid();
    $payload['partner_id'] = (string) Str::ulid();
    $buyer = $this->postJson($base.'customers/requests', $payload, ['Authorization' => 'Bearer '.$customerToken])
        ->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.partner_id', $this->customer->id)
        ->assertJsonMissingPath('data.lines.0.unit_price')
        ->assertJsonPath('data.created_by_user_id', $this->customerUser->id)->json('data.id');
    $this->getJson($base.'sales/documents/'.$buyer, ['Authorization' => 'Bearer '.$salesToken])->assertNotFound();
    $this->getJson($base.'customers/requests/'.$sale, ['Authorization' => 'Bearer '.$customerToken])->assertNotFound();
    $this->getJson($base.'admin/requests/'.$buyer, ['Authorization' => 'Bearer '.$salesToken])->assertUnauthorized();
    $this->getJson($base.'admin/requests/'.$buyer, ['Authorization' => 'Bearer '.$adminToken])->assertOk();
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
    $this->getJson($base.'customers/requests', ['Authorization' => 'Bearer '.$customerToken])->assertForbidden();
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

it('exposes unpriced requests independently of invoices and ignores customer supplied prices', function () {
    $box = Unit::create(['name' => 'Box', 'code' => 'BX']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $box->id, 'default_unit_id' => $this->unit->id, 'rate_to_default' => '10']);
    $api = 'http://apps.localhost/api/v1/customers';
    $token = $this->postJson($api.'/session', ['email' => $this->customerUser->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $auth = ['Authorization' => 'Bearer '.$token];
    $this->getJson($api.'/catalogue', $auth)->assertOk()->assertJsonCount(2, 'products.data.0.units')
        ->assertJsonMissingPath('products.data.0.units.0.unit_price')->assertJsonMissingPath('defaults.currency');
    $payload = ['request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'unit_id' => $box->id, 'quantity' => '2', 'unit_price' => '99']]];
    $id = $this->postJson($api.'/requests', $payload, $auth)->assertCreated()->assertJsonMissingPath('data.total')
        ->assertJsonMissingPath('data.lines.0.unit_price')->json('data.id');
    $this->postJson($api.'/requests', $payload, $auth)->assertCreated()->assertJsonPath('data.id', $id);
    $this->getJson($api.'/requests/'.$id, $auth)->assertOk()->assertJsonMissingPath('data.lines.0.total');
    $this->getJson($api.'/requests', $auth)->assertOk()->assertJsonMissingPath('data.0.total');
    app(TenantContext::class)->setTenant($this->tenant);
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    app(TenantConnectionManager::class)->initialize($this->database);
    app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    $request = App\Models\Operational\CustomerRequest::findOrFail($id);
    expect($request->status)->toBe('submitted')->and(App\Models\Operational\TradeDocument::count())->toBe(0)
        ->and(App\Models\Operational\StockMovement::count())->toBe(0)->and(App\Models\Operational\TradeBill::count())->toBe(0);

});

it('notifies only active customer request reviewers with access to the operational database', function () {
    ($this->openInboxContext)();
    $reviewer = create_tenant_user('reviewer@apps.test');
    $noAccess = create_tenant_user('no-access@apps.test');
    $role = Role::create(['name' => 'request-reviewer']);
    $role->permissions()->attach(Permission::where('name', 'customer-orders.review')->sole());
    $reviewer->roles()->attach($role);
    $noAccess->roles()->attach($role);
    grant_operational_database_access($reviewer, $this->database);
    $input = ['request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']]];
    $drafts = app(App\Actions\Finance\SubmitCustomerRequest::class);
    $draft = $drafts->handle($this->customerUser, $input);
    expect($drafts->handle($this->customerUser, $input)->id)->toBe($draft->id);
    $inbox = app(App\Services\Notifications\NotificationInbox::class);
    expect($inbox->count($this->admin))->toBe(1)->and($inbox->count($reviewer))->toBe(1)
        ->and($inbox->count($this->customerUser))->toBe(0)
        ->and(DB::connection('operational')->table('inbox_notifications')->where('recipient_user_id', $noAccess->id)->count())->toBe(0);
    $id = $inbox->index($this->admin)['notifications']->items()[0]['id'];
    expect(fn () => $inbox->read($reviewer, $id))->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
    $web = 'http://apps.localhost';
    $this->actingAs($this->admin, 'tenant')->getJson($web.'/notifications/unread-count')
        ->assertOk()->assertJsonPath('unreadCount', 1);
    $this->actingAs($this->admin, 'tenant')->get($web.'/notifications?filter=unread')
        ->assertOk()->assertSee('New customer request')->assertSee('Review customer request')
        ->assertSee('href="/customer-orders/'.$draft->id.'"', false);
    $this->patch($web.'/notifications/'.$id.'/read?filter=unread')
        ->assertRedirect($web.'/notifications?filter=unread')->assertSessionHas('status', 'Notification marked as read.');
    $this->get($web.'/notifications?filter=unread')->assertOk()->assertSee('You have no unread notifications.');
    $this->getJson($web.'/notifications/unread-count')->assertOk()->assertJsonPath('unreadCount', 0);
    $this->get($web.'/notifications')->assertOk()->assertSee('New customer request');
    ($this->openInboxContext)();
    $inbox->read($this->admin, $id);
    $inbox->read($reviewer, null);
    expect($inbox->count($this->admin))->toBe(0)->and($inbox->count($reviewer))->toBe(0);
});

it('filters the web review queue and checks combined demand in the default stock unit', function () {
    ($this->openInboxContext)();
    $box = Unit::create(['name' => 'Box', 'code' => 'BOX']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $box->id,
        'default_unit_id' => $this->unit->id, 'rate_to_default' => '4']);
    $stock = ['kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '5', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()];
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, $stock);
    $submit = app(App\Actions\Finance\SubmitCustomerRequest::class);
    $pending = $submit->handle($this->customerUser, [
        'reference' => 'WEB-102', 'request_key' => (string) Str::ulid(), 'lines' => [
            ['material_id' => $this->material->id, 'unit_id' => $box->id, 'quantity' => '1'],
            ['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '2'],
        ],
    ]);
    $closed = $submit->handle($this->customerUser, [
        'reference' => 'WEB-103', 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'quantity' => '1']],
    ]);
    app(App\Actions\Finance\ReviewCustomerRequest::class)->handle($this->admin, $closed->id, ['decision' => 'reject', 'reason' => 'Closed fixture']);
    $orders = 'http://apps.localhost/customer-orders';
    $this->actingAs($this->admin, 'tenant')->get($orders)
        ->assertOk()->assertSee('Pending review (1)')->assertSee('WEB-102')->assertDontSee('WEB-103');
    $this->get($orders.'?status=all&search=Buyer')->assertOk()->assertSee('WEB-102')->assertSee('WEB-103');
    $this->get($orders.'?status=all&search=WEB-103')->assertOk()->assertSee('WEB-103')->assertDontSee('WEB-102');
    $this->get($orders.'?search=unmatched')->assertOk()->assertSee('No requests match your search.');
    $this->get($orders.'/'.$pending->id)->assertOk()->assertSee('Request total')
        ->assertViewHas('stockWarnings', [$this->material->id => 'insufficient']);
    $this->getJson($orders.'/'.$pending->id.'/availability')->assertOk()
        ->assertJsonPath('stockWarnings.'.$this->material->id, 'insufficient');
    ($this->openInboxContext)();
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, array_replace($stock, [
        'quantity' => '1', 'request_key' => (string) Str::ulid(),
    ]));
    $this->getJson($orders.'/'.$pending->id.'/availability')->assertOk()
        ->assertJsonPath('status', 'submitted')->assertJsonPath('stockWarnings', []);
});

it('rolls notification events back with a failed customer transaction', function () {
    ($this->openInboxContext)();
    expect(fn () => DB::connection('operational')->transaction(function (): void {
        app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, [
            'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']],
        ]);
        expect(DB::connection('operational')->table('inbox_notifications')->count())->toBe(0);
        throw new RuntimeException('Rollback source');
    }))->toThrow(RuntimeException::class, 'Rollback source');
    expect(App\Models\Operational\TradeDocument::count())->toBe(0)
        ->and(App\Models\Operational\NotificationEvent::count())->toBe(0)
        ->and(DB::connection('operational')->table('inbox_notifications')->count())->toBe(0);
});

it('keeps delivery failures retryable without repeating the customer request', function () {
    ($this->openInboxContext)();
    Illuminate\Support\Facades\Queue::fake();
    $channel = Mockery::mock(App\Services\Notifications\DatabaseInboxChannel::class);
    $channel->shouldReceive('deliver')->once()->andThrow(new RuntimeException('Delivery unavailable'));
    $this->instance(App\Services\Notifications\DatabaseInboxChannel::class, $channel);
    $input = ['request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']]];
    $document = app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, $input);
    $event = App\Models\Operational\NotificationEvent::sole();
    expect($event->delivered_at)->toBeNull()->and(App\Models\Operational\CustomerRequest::count())->toBe(1);
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\DeliverInboxEvent::class);
    $this->app->forgetInstance(App\Services\Notifications\DatabaseInboxChannel::class);
    $publisher = app(App\Services\Notifications\InboxPublisher::class);
    $this->artisan('inbox:retry', ['--tenant' => $this->tenant->id, '--database' => $this->database->id])->assertSuccessful();
    ($this->openInboxContext)();
    $publisher->deliver($event->id, $this->tenant->id, $this->database->id);
    expect(app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, $input)->id)->toBe($document->id)
        ->and(DB::connection('operational')->table('inbox_notifications')->count())->toBe(1);
    $other = create_operational_database($this->tenant, ['name' => 'Another database']);
    expect(fn () => $publisher->deliver($event->id, $this->tenant->id, $this->database->id))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    expect(fn () => $publisher->deliver($event->id, $this->tenant->id, $this->database->id))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('keeps customer app notifications separate from staff notices owned by the same user', function () {
    ($this->openInboxContext)();
    $role = Role::create(['name' => 'customer-reviewer']);
    $role->permissions()->attach(Permission::where('name', 'customer-orders.review')->sole());
    $this->customerUser->roles()->attach($role);
    $document = app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, [
        'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']],
    ]);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, [
        'kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '5', 'reason' => 'Opening', 'request_key' => (string) Str::ulid(),
    ]);
    $decision = ['decision' => 'accept', 'currency_id' => $this->currency->id,
        'lines' => [['id' => $document->lines()->sole()->id, 'unit_price' => '5']]];
    $accepted = app(App\Actions\Finance\ReviewCustomerRequest::class)->handle($this->admin, $document->id, $decision);
    expect($accepted->created_by_user_id)->toBe($this->customerUser->id)->and($accepted->status)->toBe('accepted');
    $publisher = app(App\Services\Notifications\InboxPublisher::class);
    $publisher->publish($this->admin, $accepted, 'customer-request.accepted');
    expect(App\Models\Operational\NotificationEvent::where('kind', 'customer-request.accepted')->sole()->delivered_at)->not->toBeNull();
    expect(DB::connection('operational')->table('inbox_notifications')->where('audience', 'customer')->count())->toBe(1);
    $staffId = DB::connection('operational')->table('inbox_notifications')->where('recipient_user_id', $this->customerUser->id)->where('audience', 'staff')->value('id');
    $api = 'http://apps.localhost/api/v1/customers';
    $token = $this->postJson($api.'/session', ['email' => $this->customerUser->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $auth = ['Authorization' => 'Bearer '.$token];
    $id = $this->getJson($api.'/notifications', $auth)->assertOk()->assertJsonCount(1, 'notifications.data')
        ->assertJsonPath('notifications.data.0.kind', 'customer-request.accepted')->json('notifications.data.0.id');
    $this->patchJson($api.'/notifications/'.$staffId.'/read', [], $auth)->assertNotFound();
    $this->patchJson($api.'/notifications/'.$id.'/read', [], $auth)->assertOk()->assertJsonPath('unreadCount', 0);
    ($this->openInboxContext)();
    $role->permissions()->detach();
    expect(app(App\Services\Notifications\NotificationInbox::class)->count($this->customerUser))->toBe(0);
});

it('atomically posts sales with stock validation and idempotent retries', function () {
    ($this->openInboxContext)();
    $sales = app(App\Actions\Finance\PostAppSale::class);
    $input = ['partner_id' => $this->customer->id, 'inventory_id' => $this->inventory->id,
        'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(), 'source' => 'system',
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '2', 'unit_price' => '3']]];
    expect(fn () => $sales->handle($this->admin, $input))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(App\Models\Operational\TradeDocument::count())->toBe(0)->and(App\Models\Operational\TradeBill::count())->toBe(0);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, [
        'kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '5', 'reason' => 'Opening', 'request_key' => (string) Str::ulid(),
    ]);
    $document = $sales->handle($this->admin, $input);
    expect($document->status)->toBe('saved')->and($document->source)->toBe('sales-app')
        ->and($sales->handle($this->admin, $input)->id)->toBe($document->id)
        ->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('6.00000000')
        ->and(App\Models\Operational\StockBalance::sole()->quantity)->toBe('3')
        ->and(App\Models\Operational\StockMovement::where('kind', 'withdrawal')->count())->toBe(1);
    $partial = $input;
    $partial['request_key'] = (string) Str::ulid();
    $partial['lines'][] = $partial['lines'][0]; // Total 4, remaining stock 3: the second line must roll back the first.
    expect(fn () => $sales->handle($this->admin, $partial))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(App\Models\Operational\TradeDocument::count())->toBe(1)
        ->and(App\Models\Operational\StockBalance::sole()->quantity)->toBe('3')
        ->and(App\Models\Operational\StockMovement::where('kind', 'withdrawal')->count())->toBe(1);
    $input['lines'][0]['quantity'] = '1';
    expect(fn () => $sales->handle($this->admin, $input))->toThrow(Illuminate\Validation\ValidationException::class);
    $this->actingAs($this->admin, 'tenant')->get('http://apps.localhost/documents?source=sales-app')->assertOk()->assertSee('Sales app');
    $this->get('http://apps.localhost/documents/'.$document->id)->assertOk()->assertSee('Sales app');
});

it('exposes refreshable sales availability and keeps customer request ownership scoped', function () {
    ($this->openInboxContext)();
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, [
        'kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '5', 'reason' => 'Opening', 'request_key' => (string) Str::ulid(),
    ]);
    $request = app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, [
        'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']],
    ]);
    $api = 'http://apps.localhost/api/v1/';
    $salesToken = $this->postJson($api.'sales/session', ['email' => $this->admin->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $this->getJson($api.'sales/catalogue?inventory_id='.$this->inventory->id, ['Authorization' => 'Bearer '.$salesToken])->assertOk()
        ->assertJsonPath('availability.'.$this->material->id, '5')->assertJsonPath('materialUnits.'.$this->material->id.'.0.id', $this->unit->id);
    ($this->openInboxContext)();
    DB::connection('primary')->table('customer_app_accounts')->insert([
        'user_id' => $this->admin->id, 'database_id' => $this->database->id, 'partner_id' => $this->customer->id,
    ]);
    $otherToken = $this->postJson($api.'customers/session', ['email' => $this->admin->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $this->getJson($api.'customers/requests/'.$request->id, ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();
    $this->postJson($api.'customers/requests/'.$request->id.'/review', ['decision' => 'reject', 'reason' => 'Injected'], ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();
    $this->getJson($api.'customers/documents', ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();
    ($this->openInboxContext)();
    $other = create_operational_database($this->tenant, ['name' => 'Isolated requests']);
    grant_operational_database_access($this->admin, $other);
    app(App\Services\Tenancy\OperationalDatabaseContext::class)->setOperationalDatabase($other);
    expect(fn () => app(App\Actions\Finance\ReviewCustomerRequest::class)->handle($this->admin, $request->id, ['decision' => 'reject', 'reason' => 'Other database']))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('accepts a priced request once and rolls back all financial effects on failure', function () {
    ($this->openInboxContext)();
    $request = app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, [
        'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '2']],
    ]);
    $decision = ['decision' => 'accept', 'currency_id' => $this->currency->id, 'lines' => [['id' => $request->lines()->sole()->id, 'unit_price' => '7']]];
    $review = app(App\Actions\Finance\ReviewCustomerRequest::class);
    expect(fn () => $review->handle($this->admin, $request->id, $decision))->toThrow(Illuminate\Validation\ValidationException::class);
    expect($request->fresh()->status)->toBe('submitted')->and(App\Models\Operational\TradeDocument::count())->toBe(0)
        ->and(App\Models\Operational\NotificationEvent::where('kind', 'customer-request.accepted')->count())->toBe(0);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->admin, [
        'kind' => 'receipt', 'material_id' => $this->material->id, 'inventory_id' => $this->inventory->id,
        'unit_id' => $this->unit->id, 'quantity' => '3', 'reason' => 'Opening', 'request_key' => (string) Str::ulid(),
    ]);
    $adminApi = 'http://apps.localhost/api/v1/admin';
    $adminToken = $this->postJson($adminApi.'/session', ['email' => $this->admin->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $this->postJson($adminApi.'/requests/'.$request->id.'/review', $decision, ['Authorization' => 'Bearer '.$adminToken])
        ->assertOk()->assertJsonPath('data.status', 'accepted');
    ($this->openInboxContext)();
    $accepted = $request->fresh();
    expect($review->handle($this->admin, $request->id, $decision)->trade_document_id)->toBe($accepted->trade_document_id)
        ->and(App\Models\Operational\TradeDocument::sole()->source)->toBe('customer-request')
        ->and(App\Models\Operational\TradeDocument::sole()->total)->toBe('14.00000000')
        ->and(App\Models\Operational\TradeBill::count())->toBe(1)
        ->and(App\Models\Operational\StockBalance::sole()->quantity)->toBe('1')
        ->and(DB::connection('operational')->table('inbox_notifications')->where('audience', 'customer')->count())->toBe(1);
    $decision['lines'][0]['unit_price'] = '8';
    expect(fn () => $review->handle($this->admin, $request->id, $decision))->toThrow(Illuminate\Validation\ValidationException::class);
    $api = 'http://apps.localhost/api/v1/customers';
    $token = $this->postJson($api.'/session', ['email' => $this->customerUser->email, 'password' => 'example-password'])->assertCreated()->json('access_token');
    $this->getJson($api.'/requests/'.$request->id, ['Authorization' => 'Bearer '.$token])->assertOk()
        ->assertJsonPath('data.trade_document_id', $accepted->trade_document_id)->assertJsonPath('data.status', 'accepted')
        ->assertJsonMissingPath('data.lines.0.unit_price')->assertJsonMissingPath('data.total');
    $this->actingAs($this->admin, 'tenant')->get('http://apps.localhost/customer-orders/'.$request->id)->assertOk()->assertSee('Resulting sale invoice');
});

it('requires review and posting permissions separately and rejects requests without a financial effect', function () {
    ($this->openInboxContext)();
    $request = app(App\Actions\Finance\SubmitCustomerRequest::class)->handle($this->customerUser, [
        'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'quantity' => '1']],
    ]);
    $review = app(App\Actions\Finance\ReviewCustomerRequest::class);
    expect(fn () => $review->handle($this->customerUser, $request->id, ['decision' => 'reject', 'reason' => 'No stock']))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $reviewer = create_tenant_user('only-review@apps.test');
    grant_operational_database_access($reviewer, $this->database);
    $reviewer->permissions()->attach(Permission::where('name', 'customer-orders.review')->sole());
    expect(fn () => $review->handle($reviewer, $request->id, ['decision' => 'accept', 'currency_id' => $this->currency->id,
        'lines' => [['id' => $request->lines()->sole()->id, 'unit_price' => '1']]]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->actingAs($reviewer, 'tenant')->get('http://apps.localhost/customer-orders')->assertOk();
    $this->get('http://apps.localhost/customer-orders/'.$request->id)->assertOk()->assertSee('Accepting requires sale creation');
    ($this->openInboxContext)();
    $rejected = $review->handle($reviewer, $request->id, ['decision' => 'reject', 'reason' => 'No stock']);
    expect($rejected->status)->toBe('rejected')->and($rejected->rejection_reason)->toBe('No stock')
        ->and(App\Models\Operational\TradeDocument::count())->toBe(0)->and(App\Models\Operational\StockMovement::count())->toBe(0);
    expect(fn () => $review->handle($this->admin, $request->id, ['decision' => 'accept', 'currency_id' => $this->currency->id,
        'lines' => [['id' => $request->lines()->sole()->id, 'unit_price' => '1']]]))->toThrow(Illuminate\Validation\ValidationException::class);
});

it('migrates only identifiable unpriced drafts while preserving old invoice snapshots and notification subjects', function () {
    ($this->openInboxContext)();
    $input = ['kind' => 'sale', 'partner_id' => $this->customer->id, 'inventory_id' => $this->inventory->id,
        'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '2', 'unit_price' => '0']]];
    $bridge = app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->admin, $input);
    $bridge->forceFill(['requires_pricing' => true, 'created_by_user_id' => $this->customerUser->id])->save();
    $input['request_key'] = (string) Str::ulid();
    $input['lines'][0]['unit_price'] = '5';
    $ordinary = app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->admin, $input);
    $event = App\Models\Operational\NotificationEvent::create(['event_key' => 'customer-request.received:'.$bridge->id,
        'kind' => 'customer-request.received', 'subject_id' => $bridge->id, 'actor_user_id' => $this->customerUser->id]);
    $schema = DB::connection('operational')->getSchemaBuilder();
    $schema->drop('customer_request_lines');
    $schema->drop('customer_requests');
    $schema->table('trade_documents', fn ($table) => $table->dropIndex(['source']));
    $schema->table('trade_documents', fn ($table) => $table->dropColumn('source'));
    $default = DB::getDefaultConnection();
    try {
        DB::setDefaultConnection('operational');
        (require database_path('migrations/operational/2026_11_25_000040_create_customer_requests.php'))->up();
    } finally {
        DB::setDefaultConnection($default);
    }
    $request = App\Models\Operational\CustomerRequest::sole();
    expect($request->id)->toBe($bridge->id)->and($request->created_by_user_id)->toBe($this->customerUser->id)
        ->and($request->lines()->sole()->quantity)->toBe('2')->and($request->status)->toBe('submitted')
        ->and($bridge->fresh()->trashed())->toBeTrue()->and($ordinary->fresh()->source)->toBe('unknown')
        ->and($ordinary->fresh()->total)->toBe('10.00000000')->and(App\Models\Operational\TradeBill::count())->toBe(0);
    app(App\Services\Notifications\InboxPublisher::class)->deliver($event->id, $this->tenant->id, $this->database->id);
    expect(app(App\Services\Notifications\NotificationInbox::class)->count($this->admin))->toBe(1);
});
