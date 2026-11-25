<?php

declare(strict_types=1);

use App\Actions\Finance\PostCash;
use App\Actions\Partners\PostPartnerCash;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\Currency;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerCashEntry;
use App\Models\Operational\PartnerType;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Partners\PartnerBalances;
use App\Services\Partners\PartnerFinanceService;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('partner-finance.localhost');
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
    $this->partner = Partner::create(['name' => 'Finance partner', 'code' => 'FIN', 'is_active' => true]);
    foreach (['CUSTOMER', 'VENDOR'] as $code) {
        $type = PartnerType::create(['name' => ucfirst(mb_strtolower($code)), 'code' => $code]);
        $this->partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    }
    $this->entry = fn (array $overrides = []): array => array_replace([
        'kind' => 'receipt', 'partner_id' => $this->partner->id, 'role' => 'customer', 'cashier_id' => $this->cashier->id,
        'currency_id' => $this->currency->id, 'amount' => '100.12345678', 'reason' => 'Partner advance', 'request_key' => (string) Str::ulid(),
    ], $overrides);
    $this->base = 'http://partner-finance.localhost';
});

it('provides partner role choices and visibly explains that direct cash does not settle invoices', function () {
    $single = Partner::create(['name' => 'Single vendor', 'code' => 'SINGLE', 'is_active' => true]);
    $single->types()->attach(PartnerType::where('code', 'VENDOR')->sole(), ['id' => (string) Str::ulid()]);
    foreach (['en', 'ar'] as $locale) {
        $this->withSession(['locale' => $locale])->get($this->base.'/partner-cash/create?kind=receipt&partner_id='.$single->id)
            ->assertOk()->assertSee(__('partner-cash.unallocated', [], $locale))
            ->assertViewHas('partnerRoles', fn ($roles) => $roles[$single->id] === ['vendor']
                && count($roles[$this->partner->id]) === 2);
    }
});

it('posts exact cross-currency amounts once and preserves immutable snapshots', function () {
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $input = ($this->entry)(['currency_id' => $eur->id, 'amount' => '9999999999999999.12345678', 'rate' => '0.33333333']);
    $action = app(PostPartnerCash::class);
    $entry = $action->handle($this->user, $input);
    expect($entry->amount)->toBe('3333333299999999.70781893')->and($entry->accepted_rate)->toBe('0.33333333')
        ->and($entry->currency_rate)->toBe('2.00000000')->and($entry->cashier_rate)->toBe('1.00000000')
        ->and($entry->cashPosting->amount)->toBe('9999999999999999.12345678');
    expect($action->handle($this->user, $input)->id)->toBe($entry->id)->and(CashPosting::count())->toBe(1);
    expect(fn () => $action->handle($this->user, [...$input, 'reason' => 'Changed']))->toThrow(ValidationException::class);
    $eur->rate_to_default = '3';
    $eur->save();
    expect($entry->fresh()->currency_rate)->toBe('2.00000000');
    expect(fn () => $entry->update(['amount' => '1']))->toThrow(LogicException::class);
    expect(fn () => $entry->fresh()->delete())->toThrow(LogicException::class);
});

it('validates roles and cash atomically and prevents generic reversal bypass', function () {
    $action = app(PostPartnerCash::class);
    foreach ([['kind' => 'payment'], ['role' => 'other'], ['rate' => '2']] as $overrides) {
        expect(fn () => $action->handle($this->user, ($this->entry)($overrides)))->toThrow(ValidationException::class);
    }
    expect(PartnerCashEntry::count())->toBe(0)->and(CashPosting::count())->toBe(0)->and($this->cashier->fresh()->balance)->toBe('0');
    $entry = $action->handle($this->user, ($this->entry)());
    expect(fn () => app(PostCash::class)->handle($this->user, ['reason' => 'Bypass', 'request_key' => (string) Str::ulid()], $entry->cash_posting_id))->toThrow(ValidationException::class);
    $input = ['reason' => 'Correction', 'request_key' => (string) Str::ulid()];
    $reversal = $action->handle($this->user, $input, $entry->id);
    expect($reversal->amount)->toBe($entry->amount)->and($reversal->cashPosting->reverses_id)->toBe($entry->cash_posting_id)
        ->and($this->cashier->fresh()->balance)->toBe('0')->and(app(PartnerBalances::class)->unallocated())->toBe([]);
    expect($action->handle($this->user, $input, $entry->id)->id)->toBe($reversal->id);
    expect(fn () => $action->handle($this->user, ['reason' => 'Again', 'request_key' => (string) Str::ulid()], $entry->id))->toThrow(ValidationException::class);
});

it('keeps partner role and currency balances separate and renders the linked histories', function () {
    $action = app(PostPartnerCash::class);
    $receipt = $action->handle($this->user, ($this->entry)(['amount' => '100']));
    $action->handle($this->user, ($this->entry)(['kind' => 'payment', 'role' => 'vendor', 'amount' => '20']));
    $eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $action->handle($this->user, ($this->entry)(['currency_id' => $eur->id, 'amount' => '10']));
    $summary = app(PartnerFinanceService::class)->summaries($this->user, [$this->partner->id])[$this->partner->id];
    expect($summary['customer'][$this->currency->id]['we_owe'])->toBe('100.00000000')
        ->and($summary['vendor'][$this->currency->id]['partner_owes'])->toBe('20.00000000')
        ->and($summary['customer'][$eur->id]['we_owe'])->toBe('5.00000000');
    $this->get($this->base.'/partners')->assertOk()->assertSee('Finance partner')->assertSee('Financial position');
    $this->get($this->base.'/partners/'.$this->partner->id.'?section=partner-ledger')->assertOk()->assertSee('Partner cash ledger')->assertSee($receipt->id);
    $this->get($this->base.'/partner-cash/create?kind=payment&partner_id='.$this->partner->id)->assertOk()->assertSee('Pay partner');
    $this->get($this->base.'/ledgers')->assertOk()->assertSee('Finance partner')->assertSee('Receive from partner');
    $this->get($this->base.'/cashiers/'.$this->cashier->id.'?section=history')->assertOk()->assertSee('Partner cash ledger')->assertSee('Receive from partner');
    $this->get($this->base.'/partners/'.$this->partner->id.'?role=invalid')->assertSessionHasErrors('role');
});

it('includes partners with only direct cash movements and dates their reversals correctly', function () {
    $day = now()->toImmutable()->subDays(3)->startOfDay();
    $this->travelTo($day);
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['amount' => '100']));
    $this->travelTo($day->addDay());
    $payment = app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['kind' => 'payment', 'amount' => '25']));
    $this->travelTo($day->addDays(2));
    app(PostPartnerCash::class)->handle($this->user, ['reason' => 'Undo payment', 'request_key' => (string) Str::ulid()], $payment->id);
    $reports = app(App\Services\Accounting\BalanceReports::class);
    $before = array_values($reports->build($this->user, ['kind' => 'customer', 'cutoff' => $day->addDay()->toDateString()])['rows'])[0];
    $after = array_values($reports->build($this->user, ['kind' => 'customer'])['rows'])[0];
    expect(App\Models\Operational\TradeBill::count())->toBe(0)
        ->and($before['direct_received'])->toBe('100.00000000')->and($before['direct_paid'])->toBe('25.00000000')
        ->and($before['we_owe'])->toBe('75.00000000')->and($after['we_owe'])->toBe('100.00000000')
        ->and($after['direct_paid'])->toBe('0.00000000');
    $this->get($this->base.'/balance-reports?kind=customer')->assertOk()->assertSee('Finance partner')->assertSee('Direct cash movements');
});

it('requires financial and cash capabilities independently of contact access', function () {
    $role = Role::create(['name' => 'contacts', 'label' => 'Contacts']);
    $role->permissions()->attach(Permission::where('name', 'partners.view')->sole());
    $this->user->roles()->sync([$role->id]);
    $this->get($this->base.'/partners')->assertOk()->assertDontSee('Financial position');
    $this->get($this->base.'/partners/'.$this->partner->id)->assertOk()->assertDontSee('Partner cash ledger');
    $this->get($this->base.'/partner-cash/create')->assertForbidden();
    $role->permissions()->attach(Permission::where('name', 'partner-finance.receive')->sole());
    $this->actingAs($this->user->fresh(), 'tenant');
    $this->get($this->base.'/partner-cash/create')->assertForbidden();
    $role->permissions()->attach(Permission::where('name', 'cash-postings.deposit')->sole());
    $this->actingAs($this->user->fresh(), 'tenant');
    $this->post($this->base.'/partner-cash', ($this->entry)())->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->base.'/partners/'.$this->partner->id)->assertOk()->assertSee('Partner cash ledger')->assertDontSee('Payments and returns');
    ($this->openContext)();
    $entry = PartnerCashEntry::sole();
    $this->post($this->base.'/partner-cash/'.$entry->id.'/reverse', ['reason' => 'Unauthorized', 'request_key' => (string) Str::ulid()])->assertForbidden();
});

it('reconstructs partner advances at cutoff without creating profit or changing old snapshots', function () {
    $this->travelTo(now()->subDays(2)->startOfDay());
    $day = now()->toDateString();
    $receipt = app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['amount' => '100']));
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['kind' => 'payment', 'role' => 'vendor', 'amount' => '20']));
    $report = fn ($cutoff) => app(App\Services\Accounting\FinancialPosition::class)->build([
        'period_start' => now()->startOfYear()->toDateString(), 'opening_valuation_method' => 'manual', 'opening_inventory_value' => '0',
        'cutoff' => $cutoff, 'currency_id' => $this->currency->id, 'valuation_method' => 'manual', 'inventory_value' => '0',
        'valuation_note' => 'Count', 'rates' => [$this->currency->id => '1'],
    ], [$this->currency->id => 'USD']);
    $before = $report($day);
    expect($before['sections']['cash'])->toBe('80.00000000')->and($before['sections']['partner_advances_paid'])->toBe('20.00000000')
        ->and($before['sections']['partner_advances_received'])->toBe('100.00000000')->and($before['net_assets'])->toBe('0.00000000')
        ->and($before['profit_loss']['sections']['net_profit'] ?? $before['profit_loss']['net_profit'] ?? null)->toBe('0.00000000');
    $this->travelTo(now()->addDay());
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['amount' => '20'])); // ensure enough cash to reverse
    app(PostPartnerCash::class)->handle($this->user, ['reason' => 'Undo', 'request_key' => (string) Str::ulid()], $receipt->id);
    expect($report($day))->toMatchArray(['sections' => $before['sections'], 'assets' => $before['assets'], 'liabilities' => $before['liabilities']]);
    expect($report(now()->toDateString())['net_assets'])->toBe('0.00000000');
});

it('combines trade debts credits and standalone cash without settling a bill twice', function () {
    $inventory = App\Models\Operational\Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    $material = App\Models\Operational\Material::create(['name' => 'Steel']);
    $unit = App\Models\Operational\Unit::create(['name' => 'Piece', 'code' => 'PC']);
    App\Models\Operational\MaterialUnit::create(['material_id' => $material->id, 'unit_id' => $unit->id,
        'default_unit_id' => $unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    $make = function ($reference) use ($inventory, $material, $unit) {
        $document = app(App\Services\Finance\TradeDocumentService::class)->create($this->user, [
            'kind' => 'purchase', 'partner_id' => $this->partner->id, 'inventory_id' => $inventory->id, 'reference' => $reference,
            'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
            'lines' => [['material_id' => $material->id, 'unit_id' => $unit->id, 'quantity' => '10', 'unit_price' => '10']],
        ]);
        app(App\Services\Finance\TradeDocumentService::class)->save($this->user, $document->id, 1);

        return $document;
    };
    $source = $make('CREDIT-SOURCE');
    $target = $make('UNPAID-TARGET');
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['amount' => '200']));
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['kind' => 'payment', 'role' => 'vendor', 'amount' => '10']));
    expect(App\Models\Operational\TradeBill::where('trade_document_id', $source->id)->sole()->outstanding)->toBe('100.00000000');
    app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $source->id, [
        'cashier_id' => $this->cashier->id, 'amount' => '100', 'reason' => 'Bill payment', 'request_key' => (string) Str::ulid(),
    ]);
    $line = App\Models\Operational\TradeLine::where('trade_document_id', $source->id)->sole();
    $return = app(App\Actions\Finance\ReturnTradeMaterials::class)->handle($this->user, $source->id, [
        'mode' => 'credit', 'reason' => 'Return paid goods', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => $line->id, 'quantity' => '2.5']],
    ]);
    $summary = fn () => app(PartnerBalances::class)->current([$this->partner->id])[$this->partner->id]['vendor'][$this->currency->id];
    expect($summary()['outstanding'])->toBe('100.00000000')->and($summary()['return_credit'])->toBe('25.00000000')
        ->and($summary()['partner_owes'])->toBe('35.00000000')->and($summary()['we_owe'])->toBe('100.00000000');
    app(App\Actions\Finance\ApplyTradeCredit::class)->handle($this->user, $target->id, [
        'return_id' => $return->id, 'amount' => '5', 'reason' => 'Use credit', 'request_key' => (string) Str::ulid(),
    ]);
    expect($summary()['outstanding'])->toBe('95.00000000')->and($summary()['return_credit'])->toBe('20.00000000');
    $refund = app(App\Actions\Finance\SettleTradeBill::class)->handle($this->user, $source->id, [
        'cashier_id' => $this->cashier->id, 'amount' => '3', 'reason' => 'Refund credit', 'request_key' => (string) Str::ulid(),
    ], $return->id);
    expect($summary()['return_credit'])->toBe('17.00000000');
    foreach (['customer', 'vendor'] as $role) {
        $expected = app(PartnerBalances::class)->current([$this->partner->id])[$this->partner->id][$role][$this->currency->id];
        $report = app(App\Services\Accounting\BalanceReports::class)->build($this->user, ['kind' => $role]);
        $row = array_values($report['rows'])[0];
        expect($row['owed_to_us'])->toBe($expected['partner_owes'])->and($row['we_owe'])->toBe($expected['we_owe']);
    }
    app(App\Actions\Finance\ReverseTradeSettlement::class)->handle($this->user, $source->id, [
        'settlement_id' => $refund->id, 'reason' => 'Undo refund', 'request_key' => (string) Str::ulid(),
    ]);
    expect($summary()['return_credit'])->toBe('20.00000000');
    $detail = app(PartnerFinanceService::class)->show($this->user, $this->partner->id, ['role' => 'vendor']);
    expect($detail['documents']->total())->toBe(2)->and($detail['payments']->total())->toBe(2)
        ->and($detail['returns']->total())->toBe(1)->and($detail['credits']->total())->toBe(1)->and($detail['cash']->total())->toBe(1);
    $this->get($this->base.'/partners/'.$this->partner->id.'?section=payments')->assertOk()
        ->assertSee('CREDIT-SOURCE')->assertSee('UNPAID-TARGET')->assertSee('Use credit')->assertSee('Bill payment', false);
});

it('preserves partner ownership and balances when copying cash history', function () {
    $entry = app(PostPartnerCash::class)->handle($this->user, ($this->entry)(['amount' => '100']));
    app(PostPartnerCash::class)->handle($this->user, ['reason' => 'Correction', 'request_key' => (string) Str::ulid()], $entry->id);
    $target = create_operational_database($this->tenant, ['is_default' => false]);
    $tables = app(App\Services\Database\OperationalCopyCatalog::class)->resolve('include', ['cash_postings']);
    expect($tables)->toContain('partner_cash_entries', 'partners', 'partner_partner_type');
    $target->update(['status' => App\Enums\DatabaseStatus::PROVISIONING]);
    $counts = app(App\Services\Database\OperationalDatabaseCopy::class)->copy($this->database, $target, $tables);
    expect($counts['partner_cash_entries'])->toBe(2)->and($counts['cash_postings'])->toBe(2);
    $target->update(['status' => App\Enums\DatabaseStatus::ACTIVE]);
    grant_operational_database_access($this->user, $target);
    app(TenantConnectionManager::class)->initialize($target);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($target);
    expect(PartnerCashEntry::findOrFail($entry->id)->reversal->cashPosting->reverses_id)->toBe($entry->cash_posting_id)
        ->and(app(PartnerBalances::class)->unallocated())->toBe([]);
    expect(fn () => app(PostCash::class)->handle($this->user, ['reason' => 'Bypass', 'request_key' => (string) Str::ulid()], $entry->cash_posting_id))->toThrow(ValidationException::class);
    $empty = create_operational_database($this->tenant, ['is_default' => false]);
    app(TenantConnectionManager::class)->initialize($empty);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($empty);
    grant_operational_database_access($this->user, $empty);
    expect(app(PartnerBalances::class)->current([$this->partner->id]))->toBe([]);
    expect(fn () => app(PostPartnerCash::class)->handle($this->user, ($this->entry)()))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('rolls cash back when creating the partner record fails', function () {
    PartnerCashEntry::creating(fn () => throw new RuntimeException('Injected partner insert failure'));
    try {
        expect(fn () => app(PostPartnerCash::class)->handle($this->user, ($this->entry)()))->toThrow(RuntimeException::class, 'Injected partner insert failure');
    } finally {
        PartnerCashEntry::flushEventListeners();
        PartnerCashEntry::clearBootedModels();
    }
    expect(PartnerCashEntry::count())->toBe(0)->and(CashPosting::count())->toBe(0)
        ->and($this->cashier->fresh()->balance)->toBe('0');
});

it('retains classifications and references used by partner cash history', function () {
    app(PostPartnerCash::class)->handle($this->user, ($this->entry)());
    $guard = app(App\Services\Finance\TradeReferenceGuard::class);
    expect(fn () => $guard->archive($this->partner))->toThrow(ValidationException::class);
    $customer = $this->partner->types()->where('code', 'CUSTOMER')->sole();
    $vendor = $this->partner->types()->where('code', 'VENDOR')->sole();
    expect(fn () => app(App\Actions\ReferenceData\SaveReferenceRecord::class)->handle($this->user, App\Enums\ReferenceResource::PARTNERS, [
        'name' => $this->partner->name, 'code' => $this->partner->code, 'is_active' => true, 'version' => $this->partner->version,
        'type_ids' => [$vendor->id],
    ], $this->partner->id))->toThrow(ValidationException::class);
    expect(fn () => app(App\Actions\ReferenceData\SaveReferenceRecord::class)->handle($this->user, App\Enums\ReferenceResource::PARTNER_TYPES, [
        'name' => $customer->name, 'code' => 'CHANGED', 'version' => $customer->version,
    ], $customer->id))->toThrow(ValidationException::class);
});

it('paginates and filters partner histories without changing the current balance', function () {
    $action = app(PostPartnerCash::class);
    for ($i = 0; $i < 26; $i++) {
        $action->handle($this->user, ($this->entry)(['amount' => '1', 'reason' => 'Entry '.$i]));
    }
    $service = app(PartnerFinanceService::class);
    $second = $service->show($this->user, $this->partner->id, ['cash_page' => 2]);
    expect($second['cash']->total())->toBe(26)->and($second['cash']->count())->toBe(1)
        ->and($second['summary']['customer'][$this->currency->id]['unallocated'])->toBe('26.00000000');
    $filtered = $service->show($this->user, $this->partner->id, ['role' => 'vendor']);
    expect($filtered['cash']->total())->toBe(0)->and($filtered['summary'])->toBe($second['summary']);
    $future = $service->show($this->user, $this->partner->id, ['from' => now()->addDay()->toDateString()]);
    expect($future['cash']->total())->toBe(0)->and($future['summary'])->toBe($second['summary']);
    $this->withSession(['locale' => 'ar'])->get($this->base.'/partners/'.$this->partner->id.'?section=partner-ledger&cash_page=2')
        ->assertOk()->assertSee('السجل النقدي للشريك')->assertSee('lang="ar" dir="rtl"', false);
});

it('does not adopt a generic cash posting with a matching client request key', function () {
    $input = ($this->entry)();
    $generic = app(PostCash::class)->handle($this->user, ['kind' => 'deposit', 'cashier_id' => $input['cashier_id'],
        'amount' => $input['amount'], 'reason' => $input['reason'], 'request_key' => 'partner_'.$input['request_key']]);
    $entry = app(PostPartnerCash::class)->handle($this->user, $input);
    expect($entry->cash_posting_id)->not->toBe($generic->id)->and(CashPosting::count())->toBe(2)
        ->and($this->cashier->fresh()->balance)->toBe('200.24691356');
});
