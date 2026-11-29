<?php

declare(strict_types=1);

use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Operational\Unit;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('trade.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->user, $this->database);
    $this->actingAs($this->user, 'tenant');
    $this->openStockContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
    ($this->openStockContext)();
    $this->source = Inventory::create(['name' => 'Main warehouse', 'is_active' => true]);
    $this->destination = Inventory::create(['name' => 'Second warehouse', 'is_active' => true]);
    $this->material = Material::create(['name' => 'Steel']);
    $this->piece = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $this->box = Unit::create(['name' => 'Box', 'code' => 'BOX']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $this->piece->id,
        'default_unit_id' => $this->piece->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $this->box->id,
        'default_unit_id' => $this->piece->id, 'rate_to_default' => '12.125']);
    $this->movement = fn (array $overrides = []): array => array_replace([
        'kind' => 'receipt', 'inventory_id' => $this->source->id, 'material_id' => $this->material->id,
        'unit_id' => $this->box->id, 'quantity' => '0.1', 'reason' => 'Opening stock', 'request_key' => (string) Str::ulid(),
    ], $overrides);
    $this->base = 'http://trade.localhost';
});

it('keeps drafts stock neutral and posts stock and bill atomically on save', function () {
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $partner = App\Models\Operational\Partner::create(['name' => 'Vendor', 'code' => 'V1', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $data = ['kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->box->id, 'quantity' => '0.1', 'unit_price' => '2']]];
    $this->post($this->base.'/documents', $data)->assertRedirect()->assertSessionHas('status', 'Invoice draft saved.');
    ($this->openStockContext)();
    $document = App\Models\Operational\TradeDocument::sole();
    expect(StockMovement::count())->toBe(0)->and(App\Models\Operational\TradeBill::count())->toBe(0);
    expect(app(App\Services\Finance\TradeDocumentService::class)->create($this->user, $data)->id)->toBe($document->id);
    $path = $this->base.'/documents/'.$document->id;
    $this->get($path)->assertOk()->assertSee('Post invoice')->assertSee('This invoice is a draft.')
        ->assertSee('data-confirm="Posting this invoice updates inventory and creates a payable or receivable for the partner."', false);
    $this->post($path.'/save', ['version' => 1])->assertRedirect($path)
        ->assertSessionHas('status', 'Invoice posted. Inventory and the partner balance were updated.');
    ($this->openStockContext)();
    expect(StockBalance::sole()->quantity)->toBe('1.2125');
    foreach (['/documents', '/documents/create', '/documents/'.$document->id] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('0.20000000');
});

it('applies invoice partner date and status filters to the list and export', function () {
    App\Models\Primary\TenantSetting::query()->updateOrCreate(['key' => 'timezone'], ['value' => 'Asia/Damascus']);
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $partner = App\Models\Operational\Partner::create(['name' => 'Local Vendor', 'code' => 'V1', 'is_active' => true]);
    $other = App\Models\Operational\Partner::create(['name' => 'Other Vendor', 'code' => 'V2', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    foreach ([$partner, $other] as $vendor) {
        $vendor->types()->attach($type, ['id' => (string) Str::ulid()]);
    }
    $service = app(App\Services\Finance\TradeDocumentService::class);
    $data = ['kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $currency->id, 'reference' => 'DATE-MATCH', 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'unit_price' => '2']]];
    $first = $service->create($this->user, $data);
    $second = $service->create($this->user, [...$data, 'partner_id' => $other->id, 'reference' => 'OTHER-PARTNER', 'request_key' => (string) Str::ulid()]);
    App\Models\Operational\TradeDocument::query()->whereKey([$first->id, $second->id])
        ->update(['created_at' => '2026-11-25 22:00:00']);

    $primary = Illuminate\Support\Facades\DB::connection('primary');
    $primary->flushQueryLog();
    $primary->enableQueryLog();
    $service->index($this->user, ['partner' => 'Local']);
    $primary->disableQueryLog();
    expect(collect($primary->getQueryLog())->filter(
        fn (array $query): bool => str_contains($query['query'], 'inner join "permission_role"')
    )->count())->toBeLessThanOrEqual(2);

    $query = '?partner=Local&status=draft&from=2026-11-26&to=2026-11-26';
    $this->get($this->base.'/documents'.$query)->assertOk()->assertSee('DATE-MATCH')->assertDontSee('OTHER-PARTNER')
        ->assertSee('Export matching CSV')->assertSee('ui-table-stacked', false);
    $this->get($this->base.'/documents?status=saved')->assertOk()->assertSee('No results match these filters.');
    $this->get($this->base.'/documents?to=2026-11-25')->assertOk()->assertDontSee('DATE-MATCH');
    $response = $this->get($this->base.'/documents/export'.$query)->assertOk();
    expect($response->streamedContent())->toContain('DATE-MATCH')->not->toContain('OTHER-PARTNER');
    $this->get($this->base.'/documents/create')->assertOk()->assertSee('ui-line-editor', false);
});

it('assigns materials to multiple books and filters the catalogue and tree by book', function () {
    $one = App\Models\Operational\MaterialBook::create(['name' => 'Metals']);
    $two = App\Models\Operational\MaterialBook::create(['name' => 'Stock items']);
    $service = app(App\Services\Materials\MaterialCatalogue::class);
    $service->assignBooks($this->user, $this->material->id, ['version' => 1, 'book_ids' => [$one->id, $two->id]]);
    expect($this->material->books()->count())->toBe(2);
    Material::create(['name' => 'Unrelated material']);
    $list = app(App\Services\Materials\MaterialService::class)->index($this->user, ['book_id' => $one->id]);
    $tree = app(App\Services\Materials\MaterialService::class)->index($this->user, ['view' => 'tree', 'book_id' => $two->id]);
    expect($list['materials']->total())->toBe(1)->and($tree['materialCount'])->toBe(1);
    $this->get($this->base.'/materials?view=tree&book_id='.$one->id)->assertOk()->assertSee('Steel')->assertDontSee('Unrelated material');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=books')->assertOk()->assertSee('Metals')->assertSee('Stock items');
    $this->post($this->base.'/databases', ['driver' => 'sqlite', 'name' => 'Books copy', 'copy_source' => $this->database->id,
        'copy_mode' => 'include', 'copy_tables' => ['materials']])->assertRedirect()->assertSessionHasNoErrors();
    $copy = $this->tenant->operationalDatabases()->where('name', 'Books copy')->sole();
    app(TenantConnectionManager::class)->initialize($copy);
    expect(Material::findOrFail($this->material->id)->books()->count())->toBe(2);
});

it('imports legacy customer unit prices to cards with their exact unit and currency', function () {
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $migration = require database_path('migrations/operational/2026_11_25_000020_create_material_books_and_price_cards.php');
    $previousSchema = Illuminate\Support\Facades\Schema::getFacadeRoot();
    $previousDefault = Illuminate\Support\Facades\DB::getDefaultConnection();
    Illuminate\Support\Facades\DB::setDefaultConnection('operational');
    Illuminate\Support\Facades\Schema::swap(Illuminate\Support\Facades\Schema::connection('operational'));
    try {
        $migration->down();
        Illuminate\Support\Facades\Schema::table('material_units', function (Illuminate\Database\Schema\Blueprint $table): void {
            $table->string('customer_unit_price', 25)->nullable();
            $table->foreignUlid('customer_price_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
        });
        Illuminate\Support\Facades\DB::table('material_units')->where('material_id', $this->material->id)->where('unit_id', $this->piece->id)
            ->update(['customer_unit_price' => '4.12345678', 'customer_price_currency_id' => $currency->id]);
        $migration->up();
        $card = App\Models\Operational\MaterialPriceCard::sole();
        expect($card->price)->toBe('4.12345678')->and($card->unit_id)->toBe($this->piece->id)
            ->and($card->currency_id)->toBe($currency->id)
            ->and(Illuminate\Support\Facades\Schema::hasColumn('material_units', 'customer_unit_price'))->toBeFalse()
            ->and(Illuminate\Support\Facades\Schema::hasColumn('material_units', 'customer_price_currency_id'))->toBeFalse();
    } finally {
        Illuminate\Support\Facades\DB::setDefaultConnection($previousDefault);
        Illuminate\Support\Facades\Schema::swap($previousSchema);
    }
});

it('uses matching sale price cards and preserves stored invoice prices after card edits', function () {
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1', 'default_slot' => 1]);
    $partner = App\Models\Operational\Partner::create(['name' => 'Buyer', 'code' => 'B1', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $catalogue = app(App\Services\Materials\MaterialCatalogue::class);
    $cardInput = ['name' => 'Retail', 'unit_id' => $this->piece->id, 'currency_id' => $currency->id, 'price' => '2.50', 'is_active' => true];
    $catalogue->savePrice($this->user, $this->material->id, $cardInput);
    $card = App\Models\Operational\MaterialPriceCard::sole();
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ($this->movement)(['unit_id' => $this->piece->id, 'quantity' => '10']));
    $input = ['kind' => 'sale', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id, 'currency_id' => $currency->id,
        'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'price_card_id' => $card->id, 'unit_price' => '0.01']]];
    $trade = app(App\Services\Finance\TradeDocumentService::class);
    $draft = $trade->create($this->user, $input);
    expect(App\Models\Operational\TradeLine::sole()->unit_price)->toBe('2.50')->and($draft->total)->toBe('2.50000000');
    $catalogue->savePrice($this->user, $this->material->id, array_replace($cardInput, ['price' => '9', 'version' => 1]), $card->id);
    expect($trade->create($this->user, $input)->id)->toBe($draft->id);
    $trade->save($this->user, $draft->id, 1);
    expect(App\Models\Operational\TradeLine::sole()->unit_price)->toBe('2.50');
    $bad = $input;
    $bad['request_key'] = (string) Str::ulid();
    $bad['lines'][0]['unit_id'] = $this->box->id;
    expect(fn () => $trade->create($this->user, $bad))->toThrow(Illuminate\Validation\ValidationException::class);
    $foreign = App\Models\Operational\Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $bad = array_replace($input, ['request_key' => (string) Str::ulid(), 'currency_id' => $foreign->id]);
    expect(fn () => $trade->create($this->user, $bad))->toThrow(Illuminate\Validation\ValidationException::class);
    $catalogue->savePrice($this->user, $this->material->id, array_replace($cardInput, ['version' => 2, 'is_active' => false]), $card->id);
    expect(fn () => $trade->create($this->user, array_replace($input, ['request_key' => (string) Str::ulid()])))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    $prices = $this->base.'/materials/'.$this->material->id.'/price-cards';
    $this->get($prices)->assertOk()
        ->assertSee('aria-label="Price cards"', false)
        ->assertSeeInOrder(['Retail', 'USD', 'Inactive', 'Add price card'])
        ->assertSee('?edit='.$card->id.'#price-card-form', false);
    $this->get($prices.'?edit='.$card->id)->assertOk()
        ->assertSee('Edit price card')
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee($prices.'#price-cards-heading');
    $this->withSession(['locale' => 'ar'])->get($prices)->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('aria-label="بطاقات الأسعار"', false);
});

it('lets seeded trade roles post documents with the required stock capabilities', function (string $roleName, string $kind) {
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $partner = App\Models\Operational\Partner::create(['name' => 'Partner', 'code' => 'P1', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Trade partner', 'code' => $kind === 'sale' ? 'CUSTOMER' : 'VENDOR']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ($this->movement)(['unit_id' => $this->piece->id, 'quantity' => '10']));
    $actor = create_tenant_user('trade-operator@example.test');
    $actor->roles()->attach(Role::where('name', $roleName)->sole());
    grant_operational_database_access($actor, $this->database);
    $service = app(App\Services\Finance\TradeDocumentService::class);
    if (($roleName === 'sales' && $kind === 'purchase') || ($roleName === 'purchases' && $kind === 'sale')) {
        expect(fn () => $service->create($actor, [
            'kind' => $kind, 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
            'currency_id' => $currency->id, 'request_key' => (string) Str::ulid(),
            'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'unit_price' => '2']],
        ]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
        expect(App\Models\Operational\TradeDocument::count())->toBe(0)->and(StockBalance::sole()->quantity)->toBe('10');

        return;
    }
    $document = $service->create($actor, [
        'kind' => $kind, 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'unit_price' => '2']],
    ]);
    $service->save($actor, $document->id, 1);
    expect($document->fresh()->status)->toBe('saved')
        ->and(App\Models\Operational\TradeBill::where('trade_document_id', $document->id)->sole()->outstanding)->toBe('2.00000000')
        ->and(StockBalance::sole()->quantity)->toBe($kind === 'sale' ? '9' : '11');
})->with(['sales', 'purchases'])->with(['sale', 'purchase']);

it('rolls stock and bill back when the draft version is stale', function () {
    $currency = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $partner = App\Models\Operational\Partner::create(['name' => 'Vendor', 'code' => 'V1', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'vendor']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $document = app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->user, [
        'kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'unit_price' => '2']],
    ]);
    expect(fn () => app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 99))->toThrow(App\Exceptions\StaleRecordException::class);
    expect(StockMovement::count())->toBe(0)->and(StockBalance::count())->toBe(0)->and(App\Models\Operational\TradeBill::count())->toBe(0);
});
it('settles across currencies with a suggested rate and optional override', function () {
    $usd = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $usd->default_slot = 1;
    $usd->save();
    $eur = App\Models\Operational\Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '1.1']);
    $cashier = App\Models\Operational\Cashier::create(['name' => 'Euro safe', 'currency_id' => $eur->id, 'is_active' => true]);
    app(App\Actions\Finance\PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $cashier->id, 'amount' => '100', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()]);
    $partner = App\Models\Operational\Partner::create(['name' => 'Vendor', 'code' => 'V1', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'vendor']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $document = app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->user, [
        'kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $usd->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '1', 'unit_price' => '100']],
    ]);
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $input = ['cashier_id' => $cashier->id, 'amount' => '10', 'reason' => 'Installment', 'request_key' => (string) Str::ulid()];
    $action = app(App\Actions\Finance\SettleTradeBill::class);
    $first = $action->handle($this->user, $document->id, $input);
    expect($first->bill_amount)->toBe('11.00000000')->and($cashier->fresh()->balance)->toBe('90');
    expect($action->handle($this->user, $document->id, $input)->id)->toBe($first->id);
    $second = $action->handle($this->user, $document->id, [...$input, 'rate' => '1.2', 'request_key' => (string) Str::ulid()]);
    expect($second->bill_amount)->toBe('12.00000000')->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('77.00000000');
    expect($eur->fresh()->rate_to_default)->toBe('1.10000000');

    $syp = App\Models\Operational\Currency::create(['name' => 'Syrian pound', 'code' => 'SYP', 'rate_to_default' => '0.00607680']);
    $sypCashier = App\Models\Operational\Cashier::create(['name' => 'SYP safe', 'currency_id' => $syp->id, 'is_active' => true]);
    app(App\Actions\Finance\PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $sypCashier->id,
        'amount' => '20000', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()]);
    $weakCurrencyPayment = [...$input, 'cashier_id' => $sypCashier->id, 'amount' => '10000', 'request_key' => (string) Str::ulid()];
    expect($action->handle($this->user, $document->id, $weakCurrencyPayment)->bill_amount)->toBe('60.76800000');
    expect(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('16.23200000');
    App\Models\Primary\TenantSetting::create(['key' => 'money_decimal_places', 'value' => '2']);

    $url = $this->base.'/documents/'.$document->id;
    $this->from($url.'?section=payments')->post($url.'/pay', [...$weakCurrencyPayment, 'amount' => '3000', 'request_key' => (string) Str::ulid()])
        ->assertSessionHasErrors(['amount' => 'This payment converts to 18.2304 USD. The bill has 16.232 USD outstanding.']);
    $this->get($url.'?section=payments')->assertOk()->assertSee('0.00607680 USD/SYP')->assertSee('value="3000"', false)
        ->assertSee('16.23 <span', false)->assertSee('1.000 PC');
});

it('rejects unknown approval operations before any database mutation', function () {
    expect(fn () => app(App\Actions\Finance\ApproveTradeDocument::class)->handle($this->user, (string) Str::ulid(), 'draft', 1))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('preserves original lines and supports paid return credits and cross-currency refunds', function () {
    $usd = App\Models\Operational\Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $usd->default_slot = 1;
    $usd->save();
    $eur = App\Models\Operational\Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $safe = App\Models\Operational\Cashier::create(['name' => 'Euro safe', 'currency_id' => $eur->id, 'is_active' => true]);
    app(App\Actions\Finance\PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()]);
    $partner = App\Models\Operational\Partner::create(['name' => 'Vendor', 'code' => 'V', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'vendor']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $document = app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->user, [
        'kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $this->source->id,
        'currency_id' => $usd->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => '10', 'unit_price' => '10']],
    ]);
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $document->id, ['cashier_id' => $safe->id, 'amount' => '50', 'reason' => 'Pay', 'request_key' => (string) Str::ulid()]);
    $line = App\Models\Operational\TradeLine::sole();
    $action = app(App\Actions\Finance\ReturnTradeMaterials::class);
    $payload = ['mode' => 'credit', 'reason' => 'Return', 'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => $line->id, 'quantity' => '2.5']]];
    $credit = $action->handle($this->user, $document->id, $payload);
    expect($credit->credit_amount)->toBe('25.00000000')->and($line->fresh()->quantity)->toBe('10');
    expect($action->handle($this->user, $document->id, $payload)->id)->toBe($credit->id);
    $beforeMovements = StockMovement::count();
    $beforeReturns = App\Models\Operational\TradeReturn::count();
    expect(fn () => $action->handle($this->user, $document->id, [...$payload, 'mode' => 'refund', 'request_key' => (string) Str::ulid(), 'refund' => ['cashier_id' => $safe->id, 'amount' => '1000']]))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(StockMovement::count())->toBe($beforeMovements)->and(App\Models\Operational\TradeReturn::count())->toBe($beforeReturns);
    expect(StockBalance::sole()->quantity)->toBe('7.5')->and($safe->fresh()->balance)->toBe('50');
    $refund = $action->handle($this->user, $document->id, [...$payload, 'mode' => 'refund', 'request_key' => (string) Str::ulid(), 'refund' => ['cashier_id' => $safe->id, 'amount' => '12.5']]);
    expect($refund->credit_amount)->toBe('25.00000000')->and($safe->fresh()->balance)->toBe('62.5');
    expect(StockBalance::sole()->quantity)->toBe('5')->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('0.00000000');
    expect(App\Models\Operational\TradeSettlement::where('kind', 'refund')->sole()->bill_amount)->toBe('25.00000000');
    expect(fn () => $action->handle($this->user, $document->id, [...$payload, 'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => $line->id, 'quantity' => '6']]]))->toThrow(Illuminate\Validation\ValidationException::class);
});

beforeEach(function () {
    $this->makeDraft = function (string $kind = 'purchase', string $quantity = '10', string $price = '10') {
        $currency = App\Models\Operational\Currency::firstOrCreate(['code' => 'USD'], ['name' => 'Dollar', 'rate_to_default' => '1']);
        if (! App\Models\Operational\Currency::where('default_slot', 1)->exists()) {
            $currency->default_slot = 1;
            $currency->save();
        }
        $partner = App\Models\Operational\Partner::firstOrCreate(['code' => 'TRADE'], ['name' => 'Trade partner', 'is_active' => true]);
        foreach (['vendor', 'customer'] as $code) {
            $type = App\Models\Operational\PartnerType::firstOrCreate(['code' => $code], ['name' => $code]);
            if (! $partner->types()->whereKey($type->id)->exists()) {
                $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
            }
        }
        $payload = ['kind' => $kind, 'partner_id' => $partner->id, 'inventory_id' => $this->source->id, 'currency_id' => $currency->id,
            'request_key' => (string) Str::ulid(), 'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->piece->id, 'quantity' => $quantity, 'unit_price' => $price]]];

        return [app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->user, $payload), $payload];
    };
});

it('edits deletes and approves drafts through tenant HTTP routes', function () {
    [$document, $payload] = ($this->makeDraft)();
    $this->get($this->base.'/documents/'.$document->id.'/edit')->assertOk();
    $this->put($this->base.'/documents/'.$document->id, [...$payload, 'reference' => 'Updated', 'version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect($document->fresh()->reference)->toBe('Updated')->and(StockMovement::count())->toBe(0);
    $this->post($this->base.'/documents/'.$document->id.'/save', ['version' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/documents/'.$document->id.'/check', ['version' => 3])->assertSessionHasNoErrors();
    $this->post($this->base.'/documents/'.$document->id.'/audit', ['version' => 4])->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect($document->fresh()->status)->toBe('audited')->and(StockMovement::count())->toBe(1);
    $this->delete($this->base.'/documents/'.$document->id, ['version' => 5])->assertSessionHasErrors('record');
    ($this->openStockContext)();
    [$draft] = ($this->makeDraft)();
    $this->delete($this->base.'/documents/'.$draft->id, ['version' => 1])->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect($draft->fresh()->trashed())->toBeTrue();
});

it('keeps spare table rows out of drafts and rejects partially entered rows', function () {
    [$document, $payload] = ($this->makeDraft)();
    $this->get($this->base.'/documents/'.$document->id.'/edit')
        ->assertOk()->assertSee('data-column="3"', false)->assertSee('line-keyboard-help', false);
    $blank = ['material_id' => '', 'unit_id' => '', 'quantity' => '', 'unit_price' => ''];
    $this->put($this->base.'/documents/'.$document->id, [...$payload, 'version' => 1,
        'lines' => [...$payload['lines'], $blank],
    ])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeLine::where('trade_document_id', $document->id)->count())->toBe(1);
    $this->put($this->base.'/documents/'.$document->id, [...$payload, 'version' => 2,
        'lines' => [...$payload['lines'], [...$blank, 'material_id' => $this->material->id]],
    ])->assertSessionHasErrors();
    ($this->openStockContext)();
    expect($document->fresh()->version)->toBe(2)->and(StockMovement::count())->toBe(0);
});

it('blocks negative stock on sale save and refunds paid sales atomically', function () {
    [$document] = ($this->makeDraft)('sale');
    $save = app(App\Actions\Finance\SaveTradeDocument::class);
    expect(fn () => $save->handle($this->user, $document->id, 1))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(App\Models\Operational\TradeBill::count())->toBe(0);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ($this->movement)(['unit_id' => $this->piece->id, 'quantity' => '10']));
    $save->handle($this->user, $document->id, 1);
    $safe = App\Models\Operational\Cashier::create(['name' => 'Sales safe', 'currency_id' => $document->currency_id, 'is_active' => true]);
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $document->id, ['cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Paid sale', 'request_key' => (string) Str::ulid()]);
    $line = App\Models\Operational\TradeLine::sole();
    $return = app(App\Actions\Finance\ReturnTradeMaterials::class)->handle($this->user, $document->id, ['mode' => 'refund', 'reason' => 'Return', 'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => $line->id, 'quantity' => '1']], 'refund' => ['cashier_id' => $safe->id, 'amount' => '10']]);
    expect($safe->fresh()->balance)->toBe('90')->and(StockBalance::sole()->quantity)->toBe('1');
    $refund = App\Models\Operational\TradeSettlement::where('kind', 'refund')->sole();
    app(App\Actions\Finance\ReverseTradeSettlement::class)->handle($this->user, $document->id, ['settlement_id' => $refund->id, 'reason' => 'Correct refund', 'request_key' => (string) Str::ulid()]);
    expect($safe->fresh()->balance)->toBe('100')->and((string) app(App\Services\Finance\TradeCreditBalance::class)->remaining($return))->toBe('10.00000000');
});

it('reverses payment settlements once and restores bill outstanding', function () {
    [$document] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $safe = App\Models\Operational\Cashier::create(['name' => 'Safe', 'currency_id' => $document->currency_id, 'is_active' => true]);
    app(App\Actions\Finance\PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()]);
    $payment = app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $document->id, ['cashier_id' => $safe->id, 'amount' => '20', 'reason' => 'Pay', 'request_key' => (string) Str::ulid()]);
    $input = ['settlement_id' => $payment->id, 'reason' => 'Wrong payment', 'request_key' => (string) Str::ulid()];
    $action = app(App\Actions\Finance\ReverseTradeSettlement::class);
    $reversal = $action->handle($this->user, $document->id, $input);
    expect($action->handle($this->user, $document->id, $input)->id)->toBe($reversal->id);
    expect(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('100.00000000')->and($safe->fresh()->balance)->toBe('100');
    expect(fn () => $action->handle($this->user, $document->id, [...$input, 'request_key' => (string) Str::ulid()]))->toThrow(Illuminate\Validation\ValidationException::class);
});

it('applies retained credit only to matching partner role and currency and preserves copy dependencies', function () {
    [$source, $payload] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $source->id, 1);
    $safe = App\Models\Operational\Cashier::create(['name' => 'Credit safe', 'currency_id' => $source->currency_id, 'is_active' => true]);
    app(App\Actions\Finance\PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Opening', 'request_key' => (string) Str::ulid()]);
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $source->id, ['cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Paid', 'request_key' => (string) Str::ulid()]);
    $credit = app(App\Actions\Finance\ReturnTradeMaterials::class)->handle($this->user, $source->id, ['mode' => 'credit', 'reason' => 'Return', 'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => App\Models\Operational\TradeLine::sole()->id, 'quantity' => '5']]]);
    [$target] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $target->id, 1);
    $input = ['return_id' => $credit->id, 'amount' => '30', 'reason' => 'Apply credit', 'request_key' => (string) Str::ulid()];
    $action = app(App\Actions\Finance\ApplyTradeCredit::class);
    $application = $action->handle($this->user, $target->id, $input);
    expect($action->handle($this->user, $target->id, $input)->id)->toBe($application->id);
    expect((string) app(App\Services\Finance\TradeCreditBalance::class)->remaining($credit))->toBe('20.00000000');
    expect(App\Models\Operational\TradeBill::where('trade_document_id', $target->id)->sole()->outstanding)->toBe('70.00000000');
    expect(fn () => $action->handle($this->user, $target->id, [...$input, 'amount' => '21', 'request_key' => (string) Str::ulid()]))->toThrow(Illuminate\Validation\ValidationException::class);
    [$sale] = ($this->makeDraft)('sale');
    expect(fn () => $action->handle($this->user, $sale->id, [...$input, 'request_key' => (string) Str::ulid()]))->toThrow(Illuminate\Validation\ValidationException::class);
    $tables = app(App\Services\Database\OperationalCopyCatalog::class)->resolve('include', ['trade_documents']);
    expect($tables)->toContain('trade_lines', 'trade_bills', 'trade_returns', 'trade_settlements', 'trade_credit_applications', 'trade_settlement_reversals', 'cash_postings', 'stock_movements', 'partner_partner_type');
    expect(fn () => app(App\Services\Finance\TradeReferenceGuard::class)->archive(App\Models\Operational\Partner::findOrFail($source->partner_id)))->toThrow(Illuminate\Validation\ValidationException::class);
});

it('enforces document permissions and database grants for HTTP and direct callers', function () {
    [$document, $payload] = ($this->makeDraft)();
    $this->user->roles()->detach();
    $this->user->unsetRelation('roles');
    $this->get($this->base.'/documents')->assertForbidden();
    ($this->openStockContext)();
    expect(fn () => app(App\Actions\Finance\CreateTradeDraft::class)->handle($this->user, $payload))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->user->roles()->attach(Role::where('name', 'admin')->sole());
    $this->user->unsetRelation('roles');
    Illuminate\Support\Facades\DB::connection('primary')->table('user_database_access')->where('user_id', $this->user->id)->delete();
    expect(fn () => app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('allowlists draft line fields and exports references without spreadsheet formula execution', function () {
    [$document, $payload] = ($this->makeDraft)();
    $payload['request_key'] = (string) Str::ulid();
    $payload['reference'] = '=1+1';
    $payload['lines'][0]['stock_movement_id'] = (string) Str::ulid();
    $this->post($this->base.'/documents', $payload)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeLine::whereNot('trade_document_id', $document->id)->sole()->stock_movement_id)->toBeNull();
    $response = $this->get($this->base.'/documents/export')->assertOk()->assertDownload('trade-documents.csv');
    expect($response->streamedContent())->toContain("'=1+1");
});

it('accepts a credit return from the HTTP form with blank refund fields', function () {
    [$document] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $line = App\Models\Operational\TradeLine::sole();
    $this->post($this->base.'/documents/'.$document->id.'/return', ['mode' => 'credit', 'reason' => 'Unpaid return', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => $line->id, 'quantity' => '1']], 'refund' => ['cashier_id' => null, 'amount' => '', 'rate' => '']])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('90.00000000')->and(StockBalance::sole()->quantity)->toBe('9');
});

it('shows original returned and remaining quantities after partial returns', function () {
    [$document] = ($this->makeDraft)('purchase', '15', '25');
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $line = App\Models\Operational\TradeLine::sole();
    $service = app(App\Services\Finance\TradeDocumentService::class);
    $this->get($this->base.'/documents/'.$document->id)->assertOk()->assertDontSee('returned-materials-heading');
    ($this->openStockContext)();
    $return = fn (string $quantity) => $service->returnMaterials($this->user, $document->id, ['mode' => 'credit', 'reason' => 'Partial return',
        'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => $line->id, 'quantity' => $quantity]]]);
    $return('5');
    $shown = $service->show($this->user, $document->id)['lines']->sole();
    expect($shown->quantity)->toBe('15')->and($shown->returned_quantity)->toBe('5')
        ->and($shown->remaining_quantity)->toBe('10')->and(StockBalance::sole()->quantity)->toBe('10');
    $return('2');
    $shown = $service->show($this->user, $document->id)['lines']->sole();
    expect($shown->returned_quantity)->toBe('7')->and($shown->remaining_quantity)->toBe('8')
        ->and($line->fresh()->quantity)->toBe('15');
    $this->get($this->base.'/documents/'.$document->id)->assertOk()->assertSee('returned-materials-heading')->assertSee('Original quantity')->assertSee('Returned quantity')->assertSee('Remaining quantity')->assertSee('8.000');
});

it('offers sale materials and exact stock only from the chosen inventory with unit conversion metadata', function () {
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ($this->movement)(['unit_id' => $this->piece->id, 'quantity' => '10']));
    $unstocked = Material::create(['name' => 'Empty material']);
    $url = $this->base.'/documents/create?kind=sale&inventory_id='.$this->source->id;
    $this->getJson($url)->assertOk()->assertJsonPath('materials.'.$this->material->id, 'Steel')
        ->assertJsonPath('availability.'.$this->material->id, '10')->assertJsonMissingPath('materials.'.$unstocked->id)
        ->assertJsonFragment(['code' => 'BOX', 'rate' => '12.12500000']);
    $this->get($url)->assertOk()->assertSee('Available quantity')->assertSee('tradeLines', false);
    $this->getJson($this->base.'/documents/create?kind=sale&inventory_id='.$this->destination->id)->assertOk()->assertJsonPath('materials', []);
    $this->getJson($this->base.'/documents/create?kind=purchase&inventory_id='.$this->destination->id)->assertOk()
        ->assertJsonPath('materials.'.$unstocked->id, 'Empty material');
    $this->getJson($this->base.'/documents/create?kind=sale&inventory_id='.(string) Str::ulid())->assertNotFound();
});

it('preserves unavailable sale draft lines while exposing current availability rather than reserving stock', function () {
    [$document] = ($this->makeDraft)('sale');
    $response = $this->getJson($this->base.'/documents/'.$document->id.'/edit');
    $response->assertOk()->assertJsonPath('materials.'.$this->material->id, 'Steel')->assertJsonPath('availability', []);
    $this->get($this->base.'/documents/'.$document->id.'/edit')->assertOk()->assertSee('Unavailable material');
    ($this->openStockContext)();
    expect(StockBalance::count())->toBe(0)->and(StockMovement::count())->toBe(0);
    $this->user->roles()->detach();
    $this->actingAs($this->user->fresh(), 'tenant');
    $this->getJson($this->base.'/documents/create?kind=sale&inventory_id='.$this->source->id)->assertForbidden();
});

it('explains unpaid refunds and supports HTTP paid returns credit applications and refunds', function () {
    [$document] = ($this->makeDraft)('sale');
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ($this->movement)(['unit_id' => $this->piece->id, 'quantity' => '20']));
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $safe = App\Models\Operational\Cashier::create(['name' => 'Sales safe', 'currency_id' => $document->currency_id, 'is_active' => true]);
    $line = App\Models\Operational\TradeLine::where('trade_document_id', $document->id)->sole();
    $input = ['mode' => 'refund', 'reason' => 'Return', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => $line->id, 'quantity' => '2']], 'refund' => ['cashier_id' => $safe->id, 'amount' => '20', 'rate' => '']];
    $this->from($this->base.'/documents/'.$document->id.'?section=returns')->post($this->base.'/documents/'.$document->id.'/return', $input)
        ->assertSessionHasErrors('mode');
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeReturn::count())->toBe(0)->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('100.00000000');
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $document->id, ['cashier_id' => $safe->id, 'amount' => '100', 'reason' => 'Payment', 'request_key' => (string) Str::ulid()]);
    $this->post($this->base.'/documents/'.$document->id.'/return', array_replace($input, ['refund' => ['cashier_id' => $safe->id, 'amount' => '21']]))
        ->assertSessionHasErrors('refund.amount');
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeReturn::count())->toBe(0)->and($safe->fresh()->balance)->toBe('100');
    $this->post($this->base.'/documents/'.$document->id.'/return', array_replace($input, ['mode' => 'credit', 'refund' => null]))
        ->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    $return = App\Models\Operational\TradeReturn::sole();
    expect($return->credit_amount)->toBe('20.00000000');
    [$target] = ($this->makeDraft)('sale', '1');
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $target->id, 1);
    $this->post($this->base.'/documents/'.$target->id.'/apply-credit', ['return_id' => $return->id, 'amount' => '10', 'reason' => 'Use credit', 'request_key' => (string) Str::ulid()])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/documents/'.$document->id.'/refund', ['return_id' => $return->id, 'cashier_id' => $safe->id, 'amount' => '10', 'rate' => '', 'reason' => 'Refund remainder', 'request_key' => (string) Str::ulid()])
        ->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect((string) app(App\Services\Finance\TradeCreditBalance::class)->remaining($return))->toBe('0.00000000')
        ->and($safe->fresh()->balance)->toBe('90')
        ->and(App\Models\Operational\TradeBill::where('trade_document_id', $target->id)->sole()->outstanding)->toBe('0.00000000');
    $this->get($this->base.'/documents/'.$document->id.'?section=returns')->assertOk()->assertSee('Returns first reduce the outstanding bill.');
});

it('retains return row indexes for validation and ignores unselected blank quantities', function () {
    [$document] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $line = App\Models\Operational\TradeLine::sole();
    $input = ['mode' => 'credit', 'reason' => 'Return', 'request_key' => (string) Str::ulid(),
        'lines' => [0 => ['line_id' => $line->id, 'quantity' => ''], 5 => ['line_id' => $line->id, 'quantity' => '0']]];
    $this->post($this->base.'/documents/'.$document->id.'/return', $input)->assertSessionHasErrors('lines.5.quantity');
    $input['lines'][5]['quantity'] = '1';
    $this->post($this->base.'/documents/'.$document->id.'/return', $input)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(App\Models\Operational\TradeReturn::count())->toBe(1)->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('90.00000000');
});

it('copies complete trade aggregates and keeps workspace query counts stable as returns grow', function () {
    [$document] = ($this->makeDraft)();
    app(App\Actions\Finance\SaveTradeDocument::class)->handle($this->user, $document->id, 1);
    $line = App\Models\Operational\TradeLine::sole();
    $returnOne = fn () => app(App\Actions\Finance\ReturnTradeMaterials::class)->handle($this->user, $document->id, ['mode' => 'credit', 'reason' => 'Partial return', 'request_key' => (string) Str::ulid(), 'lines' => [['line_id' => $line->id, 'quantity' => '1']]]);
    $returnOne();
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    $measure = function () use ($connection, $document): int {
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        app(App\Services\Finance\TradeDocumentService::class)->show($this->user, $document->id);
        $count = count($connection->getQueryLog());
        $connection->disableQueryLog();

        return $count;
    };
    $baseline = $measure();
    $returnOne();
    $returnOne();
    $returnOne();
    expect($measure())->toBe($baseline);
    $this->post($this->base.'/databases', ['name' => 'Trade snapshot', 'driver' => 'sqlite', 'copy_source' => $this->database->id, 'copy_mode' => 'include', 'copy_tables' => ['trade_documents']])->assertRedirect()->assertSessionHasNoErrors();
    $copy = $this->tenant->operationalDatabases()->where('name', 'Trade snapshot')->sole();
    app(TenantConnectionManager::class)->initialize($copy);
    expect(App\Models\Operational\TradeDocument::sole()->id)->toBe($document->id)->and(App\Models\Operational\TradeReturn::count())->toBe(4);
    expect(StockBalance::sole()->quantity)->toBe('6')->and(App\Models\Operational\TradeBill::sole()->outstanding)->toBe('60.00000000');
});

it('does not resolve another operational databases document identifiers', function () {
    [$document] = ($this->makeDraft)();
    $other = create_operational_database($this->tenant, ['is_default' => false]);
    grant_operational_database_access($this->user, $other);
    app(TenantConnectionManager::class)->initialize($other);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($other);
    expect(fn () => app(App\Services\Finance\TradeDocumentService::class)->show($this->user, $document->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});
