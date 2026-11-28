<?php

declare(strict_types=1);

use App\Actions\Accounting\PostAccountingEntry;
use App\Actions\Accounting\SaveBudgetReport;
use App\Actions\Accounting\SaveCapital;
use App\Actions\Finance\PostCash;
use App\Models\Operational\AccountingEntry;
use App\Models\Operational\BudgetReport;
use App\Models\Operational\Capital;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Material;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Accounting\AccountingService;
use App\Services\Accounting\CashLedger;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('accounting.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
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
    $this->currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $this->currency->default_slot = 1;
    $this->currency->save();
    $this->cashier = Cashier::create(['name' => 'Main safe', 'currency_id' => $this->currency->id, 'is_active' => true]);
    $this->expense = Expense::create(['name' => 'Labor']);
    $this->material = Material::create(['name' => 'Steel']);
    $this->capital = app(SaveCapital::class)->handle($this->user, ['name' => 'Owner capital', 'version' => 0]);
    $this->entry = fn (array $overrides = []): array => array_replace([
        'kind' => 'capital-contribution', 'contributor_name' => 'Owner', 'currency_id' => $this->currency->id, 'cashier_id' => $this->cashier->id,
        'amount' => '100.12345678', 'reason' => 'Owner funding', 'request_key' => (string) Str::ulid(),
    ], $overrides);
    $this->budget = fn (array $overrides = []): array => array_replace([
        'period_start' => now()->startOfYear()->toDateString(), 'opening_valuation_method' => 'manual', 'opening_inventory_value' => '0',
        'cutoff' => now()->toDateString(), 'currency_id' => $this->currency->id, 'valuation_method' => 'manual', 'inventory_value' => '25.00000001',
        'valuation_note' => 'Reviewed physical count', 'rates' => [$this->currency->id => '1'], 'request_key' => (string) Str::ulid(),
    ], $overrides);
    $this->base = 'http://accounting.localhost';
});

it('adds ledger batches atomically and rejects changed retries', function () {
    $row = ['account' => 'capital:'.$this->capital->id, 'cashier_id' => $this->cashier->id,
        'currency_id' => $this->currency->id, 'credit' => '10.00000001', 'reason' => 'Funding', 'contributor_name' => 'Owner'];
    $input = ['request_key' => (string) Str::ulid(), 'rows' => [$row, array_replace($row, [
        'account' => 'expense:'.$this->expense->id, 'credit' => null, 'debit' => '3', 'reason' => 'Labor', 'contributor_name' => null])]];
    $this->get($this->base.'/ledgers')->assertOk()->assertSee('View entries')->assertSee('Opening balance');
    $input['cashier_id'] = $this->cashier->id;
    foreach ($input['rows'] as &$line) {
        unset($line['cashier_id'], $line['reason'], $line['contributor_name']);
    }
    unset($line);
    $this->post($this->base.'/ledgers/entries', $input)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/ledgers/entries', $input)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openContext)();
    expect(CashPosting::count())->toBe(2)->and($this->cashier->fresh()->balance)->toBe('7.00000001');
    $changed = $input;
    $changed['rows'][0]['credit'] = '11';
    $this->post($this->base.'/ledgers/entries', $changed)->assertSessionHasErrors('request_key');
    $failed = $input;
    $failed['request_key'] = (string) Str::ulid();
    $failed['rows'][1]['debit'] = '100';
    $this->post($this->base.'/ledgers/entries', $failed)->assertSessionHasErrors('rows.1.amount');
    ($this->openContext)();
    expect(CashPosting::count())->toBe(2)->and(AccountingEntry::count())->toBe(2)
        ->and($this->cashier->fresh()->balance)->toBe('7.00000001');
});

it('posts partner ledger rows through partner cash and rejects missing posting permissions', function () {
    $partner = App\Models\Operational\Partner::create(['name' => 'Ledger customer', 'code' => 'LC', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $input = ['request_key' => (string) Str::ulid(), 'rows' => [[
        'account' => 'customer:'.$partner->id, 'cashier_id' => $this->cashier->id,
        'currency_id' => $this->currency->id, 'credit' => '12', 'reason' => 'Receipt',
    ]]];
    $this->post($this->base.'/ledgers/entries', $input)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/ledgers/entries', $input)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openContext)();
    expect(App\Models\Operational\PartnerCashEntry::sole()->partner_id)->toBe($partner->id)
        ->and(CashPosting::count())->toBe(1)->and($this->cashier->fresh()->balance)->toBe('12');
    $reader = create_tenant_user('ledger-reader@example.test');
    $reader->permissions()->attach(Permission::where('name', 'ledgers.view')->sole());
    grant_operational_database_access($reader, $this->database);
    $input['request_key'] = (string) Str::ulid();
    $this->actingAs($reader, 'tenant')->post($this->base.'/ledgers/entries', $input)->assertForbidden();
    ($this->openContext)();
    expect(CashPosting::count())->toBe(1);
});

function valuationPurchases($test): array
{
    $inventory = App\Models\Operational\Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    $unit = App\Models\Operational\Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $box = App\Models\Operational\Unit::create(['name' => 'Box', 'code' => 'BOX']);
    foreach ([[$unit, '1', 1], [$box, '10', null]] as [$u, $rate, $slot]) {
        App\Models\Operational\MaterialUnit::create(['material_id' => $test->material->id, 'unit_id' => $u->id,
            'default_unit_id' => $unit->id, 'rate_to_default' => $rate, 'default_slot' => $slot]);
    }
    $partner = App\Models\Operational\Partner::create(['name' => 'Vendor', 'code' => 'V', 'is_active' => true]);
    $type = App\Models\Operational\PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $purchase = function ($u, string $quantity, string $price, $currency = null, bool $post = true) use ($test, $inventory, $partner) {
        $service = app(App\Services\Finance\TradeDocumentService::class);
        $record = $service->create($test->user, ['kind' => 'purchase', 'partner_id' => $partner->id, 'inventory_id' => $inventory->id,
            'currency_id' => ($currency ?? $test->currency)->id, 'request_key' => (string) Str::ulid(),
            'lines' => [['material_id' => $test->material->id, 'unit_id' => $u->id, 'quantity' => $quantity, 'unit_price' => $price]]]);
        if ($post) {
            $service->save($test->user, $record->id, 1);
        }

        return $record;
    };

    return [$inventory, $unit, $box, $purchase];
}

it('values as-of stock using last or quantity weighted prices with converted units and currencies', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $purchase($unit, '10', '2'); // 10 pieces, USD 20
    $draft = $purchase($unit, '5', '9', null, false);
    $this->travelTo($day->addDay());
    $purchase($box, '2', '30', $eur); // 20 pieces, USD 120
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, [
        'kind' => 'withdrawal', 'inventory_id' => $inventory->id, 'material_id' => $this->material->id, 'unit_id' => $unit->id,
        'quantity' => '5', 'reason' => 'Consumed', 'request_key' => (string) Str::ulid(),
    ]);
    $input = ($this->budget)(['valuation_method' => 'average', 'valuation_note' => null,
        'rates' => [$this->currency->id => '1', $eur->id => '2']]);
    $average = app(SaveBudgetReport::class)->handle($this->user, $input);
    expect($average->report['sections']['inventory'])->toBe('116.66666667')
        ->and($average->report['inventory_valuation']['materials'][0]['purchase_count'])->toBe(2)
        ->and($average->report['inventory_valuation']['materials'][0]['unit_code'])->toBe('PC')
        ->and($average->inputs)->not->toHaveKey('inventory_value');
    $last = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['valuation_method' => 'last', 'request_key' => (string) Str::ulid()]));
    expect($last->report['sections']['inventory'])->toBe('150.00000000');
    $this->get($this->base.'/budgets/'.$average->id)->assertOk()->assertSee('Steel')->assertSee('Average material price');
    $export = $this->get($this->base.'/budgets/'.$average->id.'/export')->assertOk();
    expect($export->streamedContent())->toContain('116.66666667', 'Steel');
    ($this->openContext)();
    $this->travelTo($day->addDays(2));
    app(App\Services\Finance\TradeDocumentService::class)->save($this->user, $draft->id, 1);
    $earlier = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['request_key' => (string) Str::ulid()]));
    expect($earlier->report['sections']['inventory'])->toBe('116.66666667')
        ->and($average->fresh()->report)->toBe($average->report);
    $latest = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'last', 'rates' => $input['rates']]));
    expect($latest->report['sections']['inventory'])->toBe('270.00000000');
});

it('uses dated stock withdrawals and reversals and requires a price only for positive stock', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    $movement = fn (string $kind, string $quantity) => app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, [
        'kind' => $kind, 'inventory_id' => $inventory->id, 'material_id' => $this->material->id, 'unit_id' => $unit->id,
        'quantity' => $quantity, 'reason' => 'Count', 'request_key' => (string) Str::ulid(),
    ]);
    $receipt = $movement('receipt', '4');
    expect(fn () => app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'last'])))
        ->toThrow(ValidationException::class);
    expect(app(SaveBudgetReport::class)->handle($this->user, ($this->budget)())->report['sections']['inventory'])->toBe('25.00000001');
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $receipt->id);
    expect(app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'average']))->report['sections']['inventory'])->toBe('0.00000000');
    $purchase($unit, '10', '3');
    $withdrawal = $movement('withdrawal', '2');
    $cutoff = now()->toDateString();
    expect(app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'last']))->report['sections']['inventory'])->toBe('24.00000000');
    $this->travelTo($day->addDay());
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $withdrawal->id);
    expect(app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'last']))->report['sections']['inventory'])->toBe('30.00000000')
        ->and(app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['valuation_method' => 'last', 'cutoff' => $cutoff]))->report['sections']['inventory'])->toBe('24.00000000');
});

it('validates the valuation choice and retains required manual inputs', function () {
    foreach ([['valuation_method' => 'unknown'], ['inventory_value' => null], ['valuation_note' => null]] as $invalid) {
        expect(fn () => app(SaveBudgetReport::class)->handle($this->user, ($this->budget)($invalid)))->toThrow(ValidationException::class);
    }
    $this->get($this->base.'/budgets/create')->assertOk()->assertSee('Last material price')->assertSee('Average material price')->assertSee('Manual valuation');
});

it('saves period profit and loss from posting dates returns and net expenses without double counting capital or settlements', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = now()->subDays(4)->startOfDay();
    $this->travelTo($day);
    $purchase($unit, '10', '10');
    $draft = $purchase($unit, '10', '20', null, false);
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '500']));
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['kind' => 'expense-payment', 'expense_id' => $this->expense->id, 'amount' => '5']));
    $this->travelTo($day->addDay());
    $trade = app(App\Services\Finance\TradeDocumentService::class);
    $trade->save($this->user, $draft->id, 1);
    $partner = App\Models\Operational\Partner::where('code', 'V')->sole();
    $type = App\Models\Operational\PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $sale = $trade->create($this->user, ['kind' => 'sale', 'partner_id' => $partner->id, 'inventory_id' => $inventory->id,
        'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $unit->id, 'quantity' => '8', 'unit_price' => '50']]]);
    $trade->save($this->user, $sale->id, 1);
    foreach ([[$sale, '2'], [$draft, '1']] as [$document, $quantity]) {
        $line = App\Models\Operational\TradeLine::where('trade_document_id', $document->id)->sole();
        $trade->returnMaterials($this->user, $document->id, ['mode' => 'credit', 'reason' => 'Return', 'request_key' => (string) Str::ulid(),
            'lines' => [['line_id' => $line->id, 'quantity' => $quantity]]]);
    }
    $trade->pay($this->user, $sale->id, ['cashier_id' => $this->cashier->id, 'amount' => '20', 'reason' => 'Settlement', 'request_key' => (string) Str::ulid()]);
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $safe = Cashier::create(['name' => 'Euro safe', 'currency_id' => $eur->id, 'is_active' => true]);
    $euroEntry = ['currency_id' => $eur->id, 'cashier_id' => $safe->id];
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(array_replace($euroEntry, ['amount' => '100'])));
    $expense = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(array_replace($euroEntry,
        ['kind' => 'expense-payment', 'expense_id' => $this->expense->id, 'amount' => '10'])));
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(array_replace($euroEntry,
        ['kind' => 'expense-receipt', 'expense_id' => $this->expense->id, 'amount' => '1.5'])));
    app(PostAccountingEntry::class)->handle($this->user, ['kind' => 'allocation', 'expense_id' => $this->expense->id,
        'material_id' => $this->material->id, 'currency_id' => $this->currency->id, 'amount' => '90', 'reason' => 'Classification', 'request_key' => (string) Str::ulid()]);
    $input = ($this->budget)(['period_start' => now()->toDateString(), 'opening_inventory_value' => '100', 'inventory_value' => '195',
        'rates' => [$this->currency->id => '1', $eur->id => '2']]);
    $report = app(SaveBudgetReport::class)->handle($this->user, $input);
    $pl = $report->report['profit_loss']['sections'];
    expect($pl['sales'])->toBe('400.00000000')->and($pl['sales_returns'])->toBe('100.00000000')
        ->and($pl['purchases'])->toBe('200.00000000')->and($pl['purchase_returns'])->toBe('20.00000000')
        ->and($pl['net_sales'])->toBe('300.00000000')->and($pl['net_purchases'])->toBe('180.00000000')
        ->and($pl['cost_of_goods_sold'])->toBe('85.00000000')->and($pl['gross_profit'])->toBe('215.00000000')
        ->and($pl['net_expenses'])->toBe('17.00000000')->and($pl['net_profit'])->toBe('198.00000000');
    $this->get($this->base.'/budgets/'.$report->id)->assertOk()->assertSee('record-tab-profit-loss')->assertSee('198.000');
    expect($this->get($this->base.'/budgets/'.$report->id.'/export')->assertOk()->streamedContent())->toContain('Net profit / loss', '198.00000000');
    ($this->openContext)();
    $this->travelTo($day->addDays(2));
    app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Correction', 'request_key' => (string) Str::ulid()], $expense->id);
    $earlier = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['request_key' => (string) Str::ulid()]));
    expect($earlier->report['profit_loss'])->toBe($report->report['profit_loss'])->and($report->fresh()->report)->toBe($report->report);
    $later = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['cutoff' => now()->toDateString(), 'request_key' => (string) Str::ulid()]));
    expect($later->report['profit_loss']['sections']['net_profit'])->toBe('218.00000000');
});

it('validates period inputs and handles saved reports without profit and loss snapshots', function () {
    foreach ([['period_start' => null], ['period_start' => now()->addDay()->toDateString()], ['opening_inventory_value' => null], ['opening_inventory_value' => '-1']] as $invalid) {
        expect(fn () => app(SaveBudgetReport::class)->handle($this->user, ($this->budget)($invalid)))->toThrow(ValidationException::class);
    }
    $report = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)());
    // A valuation assumption may produce negative COGS; preserve the value and flag it for review.
    $this->get($this->base.'/budgets/'.$report->id)->assertOk()->assertSee('Closing inventory exceeds opening inventory');
    ($this->openContext)();
    $legacy = $report->report;
    unset($legacy['profit_loss']);
    Illuminate\Support\Facades\DB::connection('operational')->table('budget_reports')->where('id', $report->id)->update(['report' => json_encode($legacy, JSON_THROW_ON_ERROR)]);
    $this->get($this->base.'/budgets/'.$report->id)->assertOk()->assertSee('This saved report predates period profit and loss.');
    ($this->openContext)();
    $loss = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)(['opening_inventory_value' => '100', 'inventory_value' => '0']));
    expect($loss->report['profit_loss']['sections']['net_profit'])->toBe('-100.00000000');
});

it('automatically values opening stock before the period using the closing price method', function (string $method, string $expectedOpening, string $expectedClosing) {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = Carbon\CarbonImmutable::instance(now())->startOfYear()->subDays(2);
    $this->travelTo($day);
    $purchase($unit, '10', '2');
    $draft = $purchase($unit, '10', '9', null, false);
    $this->travelTo($day->addDay());
    $purchase($unit, '20', '4');
    $this->travelTo($day->addDays(2));
    app(App\Services\Finance\TradeDocumentService::class)->save($this->user, $draft->id, 1);
    $input = ($this->budget)(['period_start' => now()->toDateString(), 'opening_valuation_method' => 'same', 'valuation_method' => $method]);
    $report = app(SaveBudgetReport::class)->handle($this->user, $input);
    $opening = $report->report['profit_loss']['opening_inventory_valuation'];
    expect($opening['method'])->toBe($method)->and($opening['cutoff'])->toBe($day->addDay()->toDateString())
        ->and($opening['total'])->toBe($expectedOpening)->and($opening['materials'][0]['quantity'])->toBe('30')
        ->and($report->report['profit_loss']['sections']['opening_inventory'])->toBe($expectedOpening)
        ->and($report->report['sections']['inventory'])->toBe($expectedClosing)
        ->and($report->inputs)->not->toHaveKey('opening_inventory_value');
    $this->get($this->base.'/budgets/'.$report->id)->assertOk()->assertSee('Opening inventory valuation')->assertSee($opening['cutoff']);
    expect($this->get($this->base.'/budgets/'.$report->id.'/export')->assertOk()->streamedContent())->toContain('Opening inventory material', $expectedOpening);
    ($this->openContext)();
    $manual = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['opening_valuation_method' => 'manual', 'opening_inventory_value' => '77', 'request_key' => (string) Str::ulid()]));
    expect($manual->report['profit_loss']['sections']['opening_inventory'])->toBe('77.00000000')
        ->and($manual->report['sections']['inventory'])->toBe($expectedClosing);
    $this->travelTo($day->addDays(3));
    $purchase($unit, '1', '100');
    $repeat = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['request_key' => (string) Str::ulid()]));
    expect($repeat->report['profit_loss'])->toBe($report->report['profit_loss'])->and($report->fresh()->report)->toBe($report->report);
})->with([['last', '120.00000000', '360.00000000'], ['average', '100.00000000', '190.00000000']]);

it('requires manual opening valuation for unpriced opening stock and handles empty opening stock', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = Carbon\CarbonImmutable::instance(now())->subDays(3)->startOfDay();
    $this->travelTo($day);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, ['kind' => 'receipt', 'inventory_id' => $inventory->id,
        'material_id' => $this->material->id, 'unit_id' => $unit->id, 'quantity' => '5', 'reason' => 'Opening stock', 'request_key' => (string) Str::ulid()]);
    $this->travelTo($day->addDay());
    $purchase($unit, '1', '10');
    $input = ($this->budget)(['period_start' => now()->toDateString(), 'opening_valuation_method' => 'same', 'valuation_method' => 'last']);
    try {
        app(SaveBudgetReport::class)->handle($this->user, $input);
        $this->fail('Unpriced opening stock must require manual valuation.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('opening_valuation_method');
    }
    $manual = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['opening_valuation_method' => 'manual', 'opening_inventory_value' => '50']));
    expect($manual->report['profit_loss']['sections']['opening_inventory'])->toBe('50.00000000');
    $empty = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['period_start' => $day->toDateString(), 'request_key' => (string) Str::ulid()]));
    expect($empty->report['profit_loss']['sections']['opening_inventory'])->toBe('0.00000000');
    foreach ([['opening_valuation_method' => 'bad'], ['opening_valuation_method' => null], ['valuation_method' => 'manual']] as $invalid) {
        expect(fn () => app(SaveBudgetReport::class)->handle($this->user, array_replace($input, $invalid)))->toThrow(ValidationException::class);
    }
});

it('renders accounting ledger and report screens without GET mutations', function () {
    foreach (['/accounting', '/accounting/create?kind=allocation', '/accounting/create?kind=expense-payment', '/accounting/create?kind=capital-contribution', '/ledgers', '/budgets', '/budgets/create'] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    ($this->openContext)();
    expect(AccountingEntry::count())->toBe(0)->and(CashPosting::count())->toBe(0)->and(BudgetReport::count())->toBe(0)->and(Capital::count())->toBe(1);
});

it('values warehouse stock using posted purchase snapshots and supports manual previews', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $purchase($unit, '10', '2');
    $purchase($box, '2', '30', $eur); // 30 PC, latest USD 6 per PC.
    $purchase($unit, '1', '999', null, false); // A draft has no purchase price effect.
    $eur->rate_to_default = '9';
    $eur->save();
    $service = app(App\Services\Inventory\InventoryStatistics::class);
    $report = $service->show($this->user, $inventory->id, []);
    expect($report['totals'][$this->currency->id])->toBe('180.00000000')
        ->and($report['missing'])->toBe(0)
        ->and($report['balances']->first()->valuation_price['price'])->toBe('6.0000000000000000');
    $manual = $service->show($this->user, $inventory->id, [
        'valuation_currency_id' => $eur->id, 'valuation_rate' => '2', 'prices' => [$this->material->id => '4.125'],
    ]);
    expect((string) $manual['manualTotal'])->toBe('247.50000000')
        ->and($manual['totals'][$this->currency->id])->toBe('180.00000000')
        ->and($this->cashier->fresh()->balance)->toBe('0');
    $this->get($this->base.'/inventories/'.$inventory->id.'?tab=statistics&section=statistics')
        ->assertOk()->assertSee('Automatic valuation')->assertSee('180.000')->assertSee('Manual valuation');
});

it('does not invent warehouse costs and enforces independent reporting access', function () {
    [$inventory, $unit] = valuationPurchases($this);
    app(App\Actions\Inventory\PostStockMovement::class)->handle($this->user, [
        'kind' => 'receipt', 'inventory_id' => $inventory->id, 'material_id' => $this->material->id, 'unit_id' => $unit->id,
        'quantity' => '3', 'reason' => 'Opening stock', 'request_key' => (string) Str::ulid(),
    ]);
    $report = app(App\Services\Inventory\InventoryStatistics::class)->show($this->user, $inventory->id, []);
    expect($report['missing'])->toBe(1)->and($report['totals'])->toBe([])
        ->and($report['balances']->first()->valuation_price)->toBeNull();
    expect(fn () => app(App\Services\Inventory\InventoryStatistics::class)->show($this->user, $inventory->id, ['valuation_rate' => '-1']))
        ->toThrow(ValidationException::class);
    $this->user->roles()->detach();
    $role = Role::create(['name' => 'warehouse-reader']);
    $role->permissions()->attach(Permission::where('name', 'inventories.view')->sole());
    $this->user->roles()->attach($role);
    $this->get($this->base.'/inventories/'.$inventory->id.'?tab=statistics')->assertForbidden();
});

it('shows exact material cost allocations by currency and subtracts reversals', function () {
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $allocate = fn (string $currency, string $amount) => app(PostAccountingEntry::class)->handle($this->user, [
        'kind' => 'allocation', 'expense_id' => $this->expense->id, 'material_id' => $this->material->id,
        'currency_id' => $currency, 'amount' => $amount, 'reason' => 'Material costs', 'request_key' => (string) Str::ulid(),
    ]);
    $allocate($this->currency->id, '12.00000001');
    $reversed = $allocate($this->currency->id, '3');
    $allocate($eur->id, '7.25');
    app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo allocation', 'request_key' => (string) Str::ulid()], $reversed->id);
    $costs = app(App\Services\Accounting\MaterialCosts::class)->summary($this->user, $this->material->id);
    expect($costs[0]['currencies'][$this->currency->id]['amount'])->toBe('12.00000001')
        ->and($costs[0]['currencies'][$eur->id]['amount'])->toBe('7.25000000');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=costs')->assertOk()->assertSee('12.000')->assertSee('EUR');
});

it('allocates directly to a material and category without cost account setup', function () {
    $this->get($this->base.'/accounting/create?kind=allocation&material_id='.$this->material->id)
        ->assertOk()->assertSee('Steel')->assertSee('Labor')->assertDontSee('name="account_id"', false);
    ($this->openContext)();
    $payload = ['kind' => 'allocation', 'material_id' => $this->material->id, 'expense_id' => $this->expense->id,
        'currency_id' => $this->currency->id, 'amount' => '4.125', 'reason' => 'Transport', 'request_key' => (string) Str::ulid()];
    $entry = app(PostAccountingEntry::class)->handle($this->user, $payload);
    expect($entry->material_id)->toBe($this->material->id)->and($entry->expense_id)->toBe($this->expense->id)
        ->and($entry->cash_posting_id)->toBeNull()->and(CashPosting::count())->toBe(0);
    $this->get($this->base.'/accounts')->assertNotFound();
    $this->get($this->base.'/account-types')->assertNotFound();
    ($this->openContext)();
    $this->material->update(['is_active' => false]);
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, array_replace($payload, ['request_key' => (string) Str::ulid()])))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('posts an expense from the material page and returns to its costs tab', function () {
    $url = $this->base.'/materials/'.$this->material->id;
    $this->get($url.'?tab=costs')->assertOk()->assertSee($url.'/expenses', false)->assertSee('name="expense_id"', false);
    $payload = ['expense_id' => $this->expense->id, 'currency_id' => $this->currency->id,
        'amount' => '8.125', 'reason' => 'Delivery', 'request_key' => (string) Str::ulid(), '_material_tab' => 'costs',
        'material_id' => (string) Str::ulid(), 'kind' => 'expense-payment'];
    $this->post($url.'/expenses', $payload)->assertRedirect($url.'?tab=costs')->assertSessionHasNoErrors();
    $this->post($url.'/expenses', $payload)->assertRedirect($url.'?tab=costs')->assertSessionHasNoErrors();
    ($this->openContext)();
    expect(AccountingEntry::count())->toBe(1)->and(AccountingEntry::sole()->material_id)->toBe($this->material->id)
        ->and(AccountingEntry::sole()->kind)->toBe('allocation')->and(CashPosting::count())->toBe(0);
    $this->get($url.'?tab=costs')->assertOk()->assertSee('8.125');
    $this->from($url.'?tab=costs')->post($url.'/expenses', array_replace($payload, ['amount' => '-1']))
        ->assertRedirect($url.'?tab=costs')->assertSessionHasErrors('amount');
    $this->get($url.'?tab=costs')->assertOk()->assertSee('name="expense_id"', false);
    $this->user->roles()->detach();
    $this->post($url.'/expenses', $payload)->assertForbidden();
});

it('posts capital contributor lines atomically and prevents conflicting batch retries', function () {
    $service = app(App\Services\Accounting\CapitalContributions::class);
    $input = ['kind' => 'capital-contribution', 'reason' => 'Initial shareholders', 'request_key' => (string) Str::ulid(),
        'lines' => [['contributor_name' => 'Alice', 'cashier_id' => $this->cashier->id, 'amount' => '100'],
            ['contributor_name' => 'Bob', 'cashier_id' => $this->cashier->id, 'amount' => '50.125']]];
    $service->post($this->user, $input);
    $service->post($this->user, $input);
    expect(AccountingEntry::count())->toBe(2)->and($this->cashier->fresh()->balance)->toBe('150.125');
    $changed = $input;
    $changed['lines'][] = $input['lines'][0];
    expect(fn () => $service->post($this->user, $changed))->toThrow(ValidationException::class);
    $withdraw = array_replace($input, ['kind' => 'capital-withdrawal', 'request_key' => (string) Str::ulid()]);
    $withdraw['lines'][1]['amount'] = '1000';
    expect(fn () => $service->post($this->user, $withdraw))->toThrow(ValidationException::class);
    expect(AccountingEntry::count())->toBe(2)->and($this->cashier->fresh()->balance)->toBe('150.125');
    $this->get($this->base.'/accounting?section=capital')->assertOk()->assertSee('Alice')->assertSee('Bob')->assertSee('Post capital lines');
    ($this->openContext)();
    $collision = (string) Str::ulid();
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['request_key' => $collision.'_0']));
    expect(fn () => $service->post($this->user, array_replace($input, ['request_key' => $collision])))->toThrow(ValidationException::class);
});

it('reconstructs capital contributor balances at the cutoff before a later reversal', function () {
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['contributor_name' => 'Alice', 'amount' => '100']));
    $this->travelTo($day->addDay());
    app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $entry->id);
    $reports = app(App\Services\Accounting\BalanceReports::class);
    $before = $reports->build($this->user, ['kind' => 'capital', 'cutoff' => $day->toDateString()]);
    $after = $reports->build($this->user, ['kind' => 'capital']);
    expect(array_values($before['rows'])[0]['balance'])->toBe('100.00000000')
        ->and(array_values($after['rows'])[0]['balance'])->toBe('0.00000000');
    $this->get($this->base.'/balance-reports?kind=capital')->assertOk()->assertSee('Alice');
    $this->get($this->base.'/balance-reports/export?kind=capital')->assertOk();
});

it('reconstructs vendor debt at the cutoff rather than reading current bills', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    $document = $purchase($unit, '10', '2');
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '100']));
    $this->travelTo($day->addDay());
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $document->id, [
        'cashier_id' => $this->cashier->id, 'amount' => '7', 'reason' => 'Payment', 'request_key' => (string) Str::ulid(),
    ]);
    $reports = app(App\Services\Accounting\BalanceReports::class);
    $before = $reports->build($this->user, ['kind' => 'vendor', 'cutoff' => $day->toDateString()]);
    $after = $reports->build($this->user, ['kind' => 'vendor']);
    expect(array_values($before['rows'])[0]['we_owe'])->toBe('20.00000000')
        ->and(array_values($after['rows'])[0]['we_owe'])->toBe('13.00000000');

    $primary = DB::connection('primary');
    $primary->flushQueryLog();
    $primary->enableQueryLog();
    expect($reports->build($this->user, [])['kind'])->toBe('customer');
    $primary->disableQueryLog();
    expect(collect($primary->getQueryLog())->filter(
        fn (array $query): bool => str_contains($query['query'], 'inner join "permission_role"')
    )->count())->toBeLessThanOrEqual(2);

    $this->user->roles()->detach();
    $this->get($this->base.'/balance-reports?kind=vendor')->assertForbidden();
});

it('lists all material inventory pairs with exact current stock and zero filters', function () {
    [$inventory, $unit, $box, $purchase] = valuationPurchases($this);
    $purchase($box, '2', '30');
    $other = App\Models\Operational\Inventory::create(['name' => 'Empty warehouse', 'is_active' => true]);
    $service = app(App\Services\Inventory\StockCensus::class);
    $all = $service->index($this->user, ['search' => 'Steel']);
    expect($all['rows']->total())->toBe(2);
    $stocked = $service->index($this->user, ['quantity' => 'nonzero']);
    expect($stocked['rows']->total())->toBe(1)
        ->and((string) $stocked['rows']->first()->quantity)->toBe('20')
        ->and($stocked['rows']->first()->unit_code)->toBe('PC');
    $zero = $service->index($this->user, ['inventory_id' => $other->id, 'quantity' => 'zero']);
    expect($zero['rows']->total())->toBe(1);
    App\Models\Operational\StockBalance::create(['inventory_id' => $other->id, 'material_id' => $this->material->id, 'quantity' => '0.00000000']);
    expect($service->index($this->user, ['quantity' => 'nonzero'])['rows']->total())->toBe(1);
    $other->delete();
    expect($service->index($this->user, [])['rows']->total())->toBe(1);
    $this->get($this->base.'/inventories/census?quantity=nonzero')->assertOk()->assertSee('Steel')->assertSee('PC');
    $this->user->roles()->detach();
    $this->get($this->base.'/inventories/census')->assertForbidden();
});

it('posts exact capital expense and allocation entries without changing production costs', function () {
    $data = ($this->entry)();
    $entry = app(PostAccountingEntry::class)->handle($this->user, $data);
    expect(app(PostAccountingEntry::class)->handle($this->user, $data)->id)->toBe($entry->id);
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, array_replace($data, ['amount' => '2'])))
        ->toThrow(ValidationException::class);
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['kind' => 'expense-payment', 'expense_id' => $this->expense->id, 'amount' => '10.12345678']));
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['kind' => 'expense-receipt', 'expense_id' => $this->expense->id, 'amount' => '1']));
    $allocation = app(PostAccountingEntry::class)->handle($this->user, [
        'kind' => 'allocation', 'expense_id' => $this->expense->id, 'material_id' => $this->material->id,
        'currency_id' => $this->currency->id, 'amount' => '7.00000001', 'reason' => 'Cost classification', 'request_key' => (string) Str::ulid(),
    ]);
    expect($this->cashier->fresh()->balance)->toBe('91')->and(CashPosting::count())->toBe(3)
        ->and($allocation->cash_posting_id)->toBeNull()->and($entry->currency_rate)->toBe('1.00000000');
    $overview = app(AccountingService::class)->index($this->user, []);
    expect($overview['capitalBalances']['USD'])->toBe('100.12345678')->and($overview['summary']['USD']['net-expense'])->toBe('9.12345678');
    expect(fn () => $entry->update(['amount' => '2']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    $this->get($this->base.'/accounting?from='.now()->toDateString().'&to='.now()->toDateString())->assertOk()->assertSee('100.123')->assertDontSee('100.12345678');
});

it('reverses linked cash and allocations exactly once and blocks standalone reversals', function () {
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)());
    $payload = ['reason' => 'Correction', 'request_key' => (string) Str::ulid()];
    expect(fn () => app(PostCash::class)->handle($this->user, $payload, $entry->cash_posting_id))->toThrow(ValidationException::class);
    $reversal = app(PostAccountingEntry::class)->handle($this->user, $payload, $entry->id);
    expect(app(PostAccountingEntry::class)->handle($this->user, $payload, $entry->id)->id)->toBe($reversal->id);
    expect($this->cashier->fresh()->balance)->toBe('0')->and($reversal->cashPosting->reverses_id)->toBe($entry->cash_posting_id);
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Again', 'request_key' => (string) Str::ulid()], $entry->id))
        ->toThrow(ValidationException::class);
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Again', 'request_key' => (string) Str::ulid()], $reversal->id))
        ->toThrow(ValidationException::class);
});

it('reverses allocations without cash and rejects reversing a spent capital contribution', function () {
    $allocation = app(PostAccountingEntry::class)->handle($this->user, ['kind' => 'allocation', 'expense_id' => $this->expense->id,
        'material_id' => $this->material->id, 'currency_id' => $this->currency->id, 'amount' => '3.00000001',
        'reason' => 'Allocation', 'request_key' => (string) Str::ulid()]);
    $reversal = app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $allocation->id);
    expect($reversal->cash_posting_id)->toBeNull()->and(CashPosting::count())->toBe(0);
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '10']));
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['kind' => 'expense-payment', 'expense_id' => $this->expense->id, 'amount' => '10']));
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $entry->id))
        ->toThrow(ValidationException::class);
    expect(CashPosting::count())->toBe(2)->and(AccountingEntry::count())->toBe(4);
});

it('rejects insufficient cash and rolls back cash when creating its accounting origin fails', function () {
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['kind' => 'capital-withdrawal'])))
        ->toThrow(ValidationException::class);
    AccountingEntry::creating(fn () => throw new RuntimeException('Injected accounting failure'));
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ($this->entry)()))->toThrow(RuntimeException::class);
    expect(CashPosting::count())->toBe(0)->and(AccountingEntry::count())->toBe(0)->and($this->cashier->fresh()->balance)->toBe('0');
});

it('rolls back a cash reversal when its linked accounting write fails', function () {
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)());
    AccountingEntry::creating(fn () => throw new RuntimeException('Injected reversal failure'));
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $entry->id))
        ->toThrow(RuntimeException::class);
    expect($this->cashier->fresh()->balance)->toBe('100.12345678')->and(CashPosting::count())->toBe(1)->and(AccountingEntry::count())->toBe(1);
});

it('rejects invalid amounts mismatched currencies and forged accounting targets', function () {
    foreach (['0', '-1', '1e3', '1.000000001', '10000000000000000'] as $amount) {
        expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => $amount])))->toThrow(ValidationException::class);
    }
    $other = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $this->post($this->base.'/accounting', ($this->entry)(['currency_id' => $other->id]))->assertSessionHasErrors('currency_id');
    $this->post($this->base.'/accounting', ($this->entry)(['expense_id' => $this->expense->id]))->assertSessionHasErrors('expense_id');
    $this->post($this->base.'/accounting', ['kind' => ['capital-contribution']])->assertForbidden();
    ($this->openContext)();
    expect(AccountingEntry::count())->toBe(0)->and(CashPosting::count())->toBe(0);
});

it('protects accounting references and capital versions', function () {
    app(PostAccountingEntry::class)->handle($this->user, [
        'kind' => 'allocation', 'expense_id' => $this->expense->id, 'material_id' => $this->material->id,
        'currency_id' => $this->currency->id, 'amount' => '1', 'reason' => 'Allocate', 'request_key' => (string) Str::ulid(),
    ]);
    $this->delete($this->base.'/expenses/'.$this->expense->id, ['version' => 1])->assertSessionHasErrors('record');
    $this->delete($this->base.'/materials/'.$this->material->id, ['version' => 1])->assertSessionHasErrors('record');
    $this->put($this->base.'/capital', ['name' => 'New name', 'version' => 1, 'amount' => '999'])->assertRedirect()->assertSessionHasNoErrors();
    $this->put($this->base.'/capital', ['name' => 'Stale', 'version' => 1])->assertStatus(409);
    ($this->openContext)();
    expect(Capital::sole()->name)->toBe('New name')->and(Capital::sole()->created_by_user_id)->toBe($this->user->id)
        ->and($this->cashier->fresh()->balance)->toBe('0');
});

it('enforces accounting permissions separately from catalogue and cash rights', function () {
    $this->user->roles()->detach();
    $this->user->permissions()->sync(Permission::whereIn('name', ['expenses.*', 'cash-postings.*'])->pluck('id'));
    $this->user->unsetRelations();
    $this->get($this->base.'/accounting')->assertForbidden();
    $this->post($this->base.'/accounting', ($this->entry)())->assertForbidden();
    ($this->openContext)();
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ($this->entry)()))->toThrow(AuthorizationException::class);
    $this->user->permissions()->sync(Permission::where('name', 'accounting.contribute')->pluck('id'));
    $this->user->unsetRelations();
    $this->get($this->base.'/accounting')->assertOk();
    $this->post($this->base.'/accounting', ($this->entry)())->assertForbidden();
    $this->get($this->base.'/accounting/export')->assertForbidden();
    $this->get($this->base.'/ledgers')->assertForbidden();
    $this->get($this->base.'/budgets')->assertForbidden();
});

it('denies revoked database and expired subscription accounting writes', function () {
    $this->user->databases()->delete();
    expect(fn () => app(PostAccountingEntry::class)->handle($this->user, ($this->entry)()))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    grant_operational_database_access($this->user, $this->database);
    $this->tenant->subscriptions()->firstOrFail()->update(['starts_at' => now()->subMonths(2), 'ends_at' => now()->subMonth(), 'grace_ends_at' => null]);
    app(App\Services\Plans\PlanResolver::class)->forget($this->tenant);
    $this->get($this->base.'/accounting')->assertOk();
    $this->post($this->base.'/accounting', ($this->entry)())->assertForbidden();
});

it('saves exact immutable cutoff reports and reconstructs historical cash instead of current balances', function () {
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)());
    $input = ($this->budget)();
    $first = app(SaveBudgetReport::class)->handle($this->user, $input);
    expect($first->report['sections']['cash'])->toBe('100.12345678')->and($first->report['sections']['capital'])->toBe('100.12345678')
        ->and($first->report['assets'])->toBe('125.12345679')->and($first->report['residual'])->toBe('25.00000001');
    $this->travelTo($day->addDay());
    app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo funding', 'request_key' => (string) Str::ulid()], $entry->id);
    $sameDate = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['request_key' => (string) Str::ulid()]));
    expect($sameDate->report['sections'])->toBe($first->report['sections'])
        ->and($this->cashier->fresh()->balance)->toBe('0');
    $today = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)());
    expect($today->report['sections']['cash'])->toBe('0.00000000')->and($today->report['sections']['capital'])->toBe('0.00000000');
    expect(app(SaveBudgetReport::class)->handle($this->user, $input)->id)->toBe($first->id);
    expect(fn () => $first->update(['report' => []]))->toThrow(LogicException::class);
    $this->get($this->base.'/budgets/'.$first->id)->assertOk()->assertSee('125.123')->assertSee('Reviewed physical count');
    $this->get($this->base.'/budgets/'.$first->id.'/export')->assertOk()->assertDownload('budgets.csv');
});

it('uses explicit report rates and rejects missing forged or nonunit reporting rates', function () {
    $other = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $cashier = Cashier::create(['name' => 'Euro safe', 'currency_id' => $other->id, 'is_active' => true]);
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['currency_id' => $other->id, 'cashier_id' => $cashier->id, 'amount' => '0.00000001']));
    expect(fn () => app(SaveBudgetReport::class)->handle($this->user, ($this->budget)()))->toThrow(ValidationException::class);
    $data = ($this->budget)(['rates' => [$this->currency->id => '1', $other->id => '1.5']]);
    $report = app(SaveBudgetReport::class)->handle($this->user, $data);
    expect($report->report['sections']['cash'])->toBe('0.00000002')->and($report->report['sections']['capital'])->toBe('0.00000002');
    $other->update(['rate_to_default' => '9']);
    expect($report->fresh()->report)->toBe($report->report);
    $data['rates'][$this->currency->id] = '2';
    $data['request_key'] = (string) Str::ulid();
    expect(fn () => app(SaveBudgetReport::class)->handle($this->user, $data))->toThrow(ValidationException::class);
});

it('reconciles dated trade obligations returns retained credits and later payment corrections', function () {
    $day = now()->subDays(4)->startOfDay();
    $this->travelTo($day);
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '500']));
    $inventory = App\Models\Operational\Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    $unit = App\Models\Operational\Unit::create(['name' => 'Piece', 'code' => 'PC']);
    App\Models\Operational\MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $unit->id,
        'default_unit_id' => $unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    $partner = App\Models\Operational\Partner::create(['name' => 'Trading partner', 'code' => 'P1', 'is_active' => true]);
    foreach (['CUSTOMER', 'VENDOR'] as $code) {
        $type = App\Models\Operational\PartnerType::create(['name' => $code, 'code' => $code]);
        $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    }
    $trade = app(App\Services\Finance\TradeDocumentService::class);
    $make = function (string $kind, string $quantity, string $price) use ($inventory, $unit, $partner, $trade) {
        $record = $trade->create($this->user, ['kind' => $kind, 'partner_id' => $partner->id, 'inventory_id' => $inventory->id,
            'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
            'lines' => [['material_id' => $this->material->id, 'unit_id' => $unit->id, 'quantity' => $quantity, 'unit_price' => $price]]]);
        $trade->save($this->user, $record->id, 1);

        return $record;
    };
    $pay = fn (string $amount): array => ['cashier_id' => $this->cashier->id, 'amount' => $amount, 'reason' => 'Payment', 'request_key' => (string) Str::ulid()];
    $purchase = $make('purchase', '10', '10');
    $payment = $trade->pay($this->user, $purchase->id, $pay('40'));
    $sale = $make('sale', '5', '20');
    $trade->pay($this->user, $sale->id, $pay('80'));
    $line = App\Models\Operational\TradeLine::where('trade_document_id', $sale->id)->sole();
    $return = $trade->returnMaterials($this->user, $sale->id, ['mode' => 'credit', 'reason' => 'Returned goods', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => $line->id, 'quantity' => '2']]]);
    $trade->refund($this->user, $sale->id, $return->id, $pay('10'));
    $input = ($this->budget)();
    $first = app(SaveBudgetReport::class)->handle($this->user, $input);
    expect($first->report['sections']['cash'])->toBe('530.00000000')
        ->and($first->report['sections']['receivables'])->toBe('0.00000000')
        ->and($first->report['sections']['payables'])->toBe('60.00000000')
        ->and($first->report['sections']['customer_credits'])->toBe('10.00000000');
    $this->travelTo($day->addDay());
    app(App\Actions\Finance\ReverseTradeSettlement::class)->handle($this->user, $purchase->id,
        ['settlement_id' => $payment->id, 'reason' => 'Correction', 'request_key' => (string) Str::ulid()]);
    $target = $make('sale', '1', '20');
    app(App\Actions\Finance\ApplyTradeCredit::class)->handle($this->user, $target->id,
        ['return_id' => $return->id, 'amount' => '10', 'reason' => 'Apply credit', 'request_key' => (string) Str::ulid()]);
    $earlier = app(SaveBudgetReport::class)->handle($this->user, array_replace($input, ['request_key' => (string) Str::ulid()]));
    expect($earlier->report['sections'])->toBe($first->report['sections']);
    $later = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)());
    expect($later->report['sections']['cash'])->toBe('570.00000000')
        ->and($later->report['sections']['payables'])->toBe('100.00000000')
        ->and($later->report['sections']['receivables'])->toBe('10.00000000')
        ->and($later->report['sections']['customer_credits'])->toBe('0.00000000');
});

it('reconstructs cashier opening closing and transfer reversals at each cutoff', function () {
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '100']));
    $destination = Cashier::create(['name' => 'Branch', 'currency_id' => $this->currency->id, 'is_active' => true]);
    $this->travelTo($day->addDay());
    $transfer = app(PostCash::class)->handle($this->user, ['kind' => 'transfer', 'cashier_id' => $this->cashier->id,
        'destination_id' => $destination->id, 'amount' => '30', 'reason' => 'Branch funding', 'request_key' => (string) Str::ulid()]);
    $balanceQueries = 0;
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$balanceQueries): void {
        if (str_contains($query->sql, '"cash_postings"."created_at" <= ')) {
            $balanceQueries++;
        }
    });
    $result = app(AccountingService::class)->ledger($this->user, ['from' => now()->toDateString(), 'to' => now()->toDateString(), 'cashier_id' => $this->cashier->id]);
    expect($balanceQueries)->toBe(1);
    expect($result['opening'][$this->currency->id])->toBe('100.00000000')->and($result['closing'][$this->currency->id])->toBe('70.00000000');
    expect(app(CashLedger::class)->balances(now()->endOfDay()->toDateTimeString())[$this->currency->id])->toBe('100.00000000');
    app(PostCash::class)->handle($this->user, ['reason' => 'Wrong branch', 'request_key' => (string) Str::ulid()], $transfer->id);
    expect(app(CashLedger::class)->balances(now()->endOfDay()->toDateTimeString(), $destination->id)[$this->currency->id])->toBe('0.00000000');
    $this->get($this->base.'/ledgers?from='.now()->toDateString().'&cashier_id='.$this->cashier->id)->assertOk();
});

it('copies accounting origins cash reversals and report snapshots without replaying them', function () {
    $entry = app(PostAccountingEntry::class)->handle($this->user, ($this->entry)());
    app(PostAccountingEntry::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $entry->id);
    $report = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)());
    $this->post($this->base.'/databases', ['name' => 'Accounting copy', 'driver' => 'sqlite', 'copy_mode' => 'include',
        'copy_source' => $this->database->id, 'copy_tables' => ['cashiers', 'budget_reports']])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Accounting copy')->sole();
    app(TenantConnectionManager::class)->initialize($target);
    expect(AccountingEntry::count())->toBe(2)->and(CashPosting::count())->toBe(2)
        ->and(Cashier::findOrFail($this->cashier->id)->balance)->toBe('0')->and(BudgetReport::findOrFail($report->id)->report)->toBe($report->report);
});

it('deletes only the selected report with permission and optimistic version checks', function () {
    $record = app(SaveBudgetReport::class)->handle($this->user, ($this->budget)());
    $this->delete($this->base.'/budgets/'.$record->id, ['version' => 99])->assertStatus(409);
    $this->delete($this->base.'/budgets/'.$record->id, ['version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->base.'/budgets/'.$record->id)->assertNotFound();
});

it('rejects identifiers from another operational database', function () {
    $other = create_operational_database($this->tenant);
    grant_operational_database_access($this->user, $other);
    app(TenantConnectionManager::class)->initialize($other);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($other);
    $currency = Currency::create(['name' => 'Foreign', 'code' => 'F', 'rate_to_default' => '1']);
    $cashier = Cashier::create(['name' => 'Foreign safe', 'currency_id' => $currency->id, 'is_active' => true]);
    ($this->openContext)();
    $this->post($this->base.'/accounting', ($this->entry)(['cashier_id' => $cashier->id]))->assertNotFound();
    $this->get($this->base.'/ledgers?cashier_id='.$cashier->id)->assertNotFound();
    ($this->openContext)();
    expect(CashPosting::count())->toBe(0)->and(AccountingEntry::count())->toBe(0);
});

it('exports safe CSV and keeps accounting list queries bounded as entries grow', function () {
    app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['reason' => '=HYPERLINK("bad")']));
    $first = [];
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$first): void {
        if ($query->connectionName === 'operational' && str_starts_with(mb_strtolower($query->sql), 'select')) {
            $first[] = $query->sql;
        }
    });
    app(AccountingService::class)->index($this->user, []);
    $count = count($first);
    for ($i = 0; $i < 15; $i++) {
        app(PostAccountingEntry::class)->handle($this->user, ($this->entry)(['amount' => '0.00000001']));
    }
    $first = [];
    app(AccountingService::class)->index($this->user, []);
    expect(count($first))->toBeLessThanOrEqual($count);
    $response = $this->get($this->base.'/accounting/export')->assertOk();
    expect($response->streamedContent())->toContain("'=HYPERLINK");
});
