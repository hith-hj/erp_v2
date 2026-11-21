<?php

declare(strict_types=1);

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerType;
use App\Models\Operational\TradeLine;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Finance\TradeDocumentService;
use App\Services\Inventory\StockService;
use App\Services\Materials\MaterialStatistics;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('statistics.localhost');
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
    $this->material = Material::create(['name' => 'Steel']);
    $this->unit = Unit::create(['name' => 'Box', 'code' => 'BOX']);
    $baseUnit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $baseUnit->id,
        'default_unit_id' => $baseUnit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    MaterialUnit::create(['material_id' => $this->material->id, 'unit_id' => $this->unit->id,
        'default_unit_id' => $baseUnit->id, 'rate_to_default' => '10']);
    $this->inventory = Inventory::create(['name' => 'Warehouse', 'is_active' => true]);
    $this->currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $partner = Partner::create(['name' => 'Supplier', 'code' => 'V', 'is_active' => true]);
    $type = PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $partner->types()->attach($type, ['id' => (string) Str::ulid()]);
    $this->purchase = fn () => app(TradeDocumentService::class)->create($this->user, [
        'kind' => 'purchase', 'inventory_id' => $this->inventory->id, 'partner_id' => $partner->id,
        'currency_id' => $this->currency->id, 'request_key' => (string) Str::ulid(),
        'lines' => [['material_id' => $this->material->id, 'unit_id' => $this->unit->id,
            'quantity' => '2', 'unit_price' => '900719925474099.12345678']],
    ]);
    $this->filters = ['material_id' => $this->material->id];
    $this->url = 'http://statistics.localhost/material-statistics';
});

afterEach(function () {
    Tests\Support\Wave7Driver::cleanup($this);
});

it('uses the workspace day for report filters and leaves event storage in UTC', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-11-20 22:00:00', 'UTC'));
    App\Models\Primary\TenantSetting::create(['key' => 'timezone', 'value' => 'Asia/Damascus']);
    $posted = ($this->purchase)();
    app(TradeDocumentService::class)->save($this->user, $posted->id, 1);
    expect(App\Models\Operational\StockMovement::sole()->created_at->toDateTimeString())->toBe('2026-11-20 22:00:00');
    $report = $this->url.'?material_id='.$this->material->id;
    $this->get($report.'&from=2026-11-21&to=2026-11-21')->assertOk()->assertSee('2026-11-21 01:00:00');
    $this->get($report.'&from=2026-11-20&to=2026-11-20')->assertOk()->assertDontSee('2026-11-21 01:00:00');
});

it('reports exact posted amounts and dated returns without repricing history or including drafts', function () {
    $this->travelTo(now()->subDays(3)->startOfDay());
    $posted = ($this->purchase)();
    $this->travel(1)->days();
    app(TradeDocumentService::class)->save($this->user, $posted->id, 1);
    $postedDate = now()->toDateString();
    ($this->purchase)();
    $this->travel(1)->days();
    app(TradeDocumentService::class)->returnMaterials($this->user, $posted->id, [
        'mode' => 'credit', 'reason' => 'Damaged', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => TradeLine::where('trade_document_id', $posted->id)->sole()->id, 'quantity' => '0.5']],
    ]);
    $this->currency->rate_to_default = '3';
    $this->currency->save();
    $service = app(MaterialStatistics::class);
    $result = $service->index($this->user, $this->filters);
    expect($result['entries']->total())->toBe(2)
        ->and($result['summary']['USD'])->toBe(['purchase' => '1801439850948198.24691356', 'purchase-return' => '450359962737049.56172839'])
        ->and($result['entries']->first()->currency_rate)->toBe('1.00000000')
        ->and($result['entries']->first()->normalized_quantity)->toBe('5');
    $prior = $service->index($this->user, $this->filters + ['to' => $postedDate]);
    expect($prior['entries']->total())->toBe(1)
        ->and($prior['summary']['USD'])->not->toHaveKey('purchase-return');
    expect($service->index($this->user, $this->filters + ['kind' => 'sale'])['entries']->total())->toBe(0);
    $this->get($this->url.'?'.http_build_query($this->filters))->assertOk()->assertSee('Steel')->assertSee('BOX')->assertSee('PC');
});

it('separates report permission from material and document permissions', function () {
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'materials.*')->sole());
    $this->user->unsetRelation('roles')->unsetRelation('permissions');
    $this->get($this->url)->assertForbidden();
    ($this->openContext)();
    expect(fn () => app(MaterialStatistics::class)->index($this->user, []))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->user->permissions()->attach(Permission::where('name', 'material-reports.view')->sole());
    $this->user->unsetRelation('roles')->unsetRelation('permissions');
    $this->get($this->url)->assertOk()->assertSee('Select a material to view its posted trade history.');
    $this->get('http://statistics.localhost/documents')->assertForbidden();
});

it('shows material balances and a single stock history across posting sources', function () {
    $url = 'http://statistics.localhost/materials/'.$this->material->id;
    $this->get($url.'?tab=distribution')->assertOk()->assertSee('No inventory balances for this material.');
    $this->get($url.'?tab=movements')->assertOk()->assertSee('No stock movements yet.');

    ($this->openContext)();
    $document = ($this->purchase)();
    $trade = app(TradeDocumentService::class);
    $trade->save($this->user, $document->id, 1);
    $trade->returnMaterials($this->user, $document->id, [
        'mode' => 'credit', 'reason' => 'Damaged', 'request_key' => (string) Str::ulid(),
        'lines' => [['line_id' => TradeLine::where('trade_document_id', $document->id)->sole()->id, 'quantity' => '0.5']],
    ]);

    $destination = Inventory::create(['name' => 'Receiving dock', 'is_active' => true]);
    app(StockService::class)->post($this->user, [
        'kind' => 'transfer', 'inventory_id' => $this->inventory->id, 'destination_id' => $destination->id,
        'material_id' => $this->material->id, 'unit_id' => $this->unit->id, 'quantity' => '0.25',
        'reason' => 'Relocation', 'request_key' => (string) Str::ulid(),
    ]);

    $this->get($url.'?tab=distribution')->assertOk()->assertSee('Total on hand')->assertSee('15 PC')
        ->assertSee('Receiving dock')->assertSee('2.5 PC')->assertSee('12.5 PC');
    $this->get($url.'?tab=movements')->assertOk()->assertViewHas('movements', fn ($movements) => $movements->total() === 3)
        ->assertSee('Purchase')->assertSee('Purchase return')->assertSee('Transfer')->assertSee('Receiving dock');

    ($this->openContext)();
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'materials.*')->sole());
    $this->user->unsetRelations();
    $this->get($url.'?tab=movements')->assertOk()->assertViewMissing('movements')->assertDontSee('Relocation');
    $this->get($url.'?tab=distribution')->assertOk()->assertViewMissing('balances')->assertDontSee('Receiving dock');
});

it('validates dates and selected database identifiers and rejects revoked access', function () {
    $this->get($this->url.'?from=2026-11-17&to=2026-11-01')->assertSessionHasErrors('to');
    $this->get($this->url.'?material_id='.(string) Str::ulid())->assertNotFound();
    $this->get($this->url.'?inventory_id='.(string) Str::ulid())->assertNotFound();
    ($this->openContext)();
    App\Models\Primary\UserDatabaseAccess::query()->where('user_id', $this->user->id)->delete();
    expect(fn () => app(MaterialStatistics::class)->index($this->user, $this->filters))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('keeps pagination and query counts bounded and preserves archived labels', function () {
    for ($i = 0; $i < 27; $i++) {
        $document = ($this->purchase)();
        app(TradeDocumentService::class)->save($this->user, $document->id, 1);
    }
    $service = app(MaterialStatistics::class);
    $first = $service->index($this->user, $this->filters);
    expect($first['entries']->total())->toBe(27)->and($first['entries']->count())->toBe(25);
    $second = $service->index($this->user, $this->filters + ['page' => 2]);
    expect($second['entries']->count())->toBe(2)
        ->and($second['entries']->pluck('event_id')->intersect($first['entries']->pluck('event_id'))->count())->toBe(0);
    $other = Inventory::create(['name' => 'Other', 'is_active' => true]);
    expect($service->index($this->user, $this->filters + ['inventory_id' => $other->id])['entries']->total())->toBe(0);
    $this->material->delete();
    $this->inventory->delete();
    expect($service->index($this->user, $this->filters)['entries']->first()->inventory_name)->toBe('Warehouse');
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    $connection->enableQueryLog();
    $service->index($this->user, $this->filters);
    $queries = $connection->getQueryLog();
    $connection->disableQueryLog();
    expect(count($queries))->toBeLessThanOrEqual(8);
});

it('does not resolve material ids from another operational database', function () {
    $otherDatabase = create_operational_database($this->tenant);
    grant_operational_database_access($this->user, $otherDatabase);
    app(TenantConnectionManager::class)->initialize($otherDatabase);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($otherDatabase);
    $foreign = Material::create(['name' => 'Foreign private material']);
    ($this->openContext)();
    expect(fn () => app(MaterialStatistics::class)->index($this->user, ['material_id' => $foreign->id]))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('exports exact material history with an independent permission and required selection', function () {
    $document = ($this->purchase)();
    app(TradeDocumentService::class)->save($this->user, $document->id, 1);
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'material-reports.view')->sole());
    $this->user->unsetRelations();
    $url = 'http://statistics.localhost/material-statistics/export?'.http_build_query($this->filters);
    $this->get($url)->assertForbidden();
    ($this->openContext)();
    $this->user->permissions()->sync(Permission::where('name', 'material-reports.export')->pluck('id'));
    $this->user->unsetRelations();
    $csv = $this->get($url)->assertOk()->assertDownload('material-statistics.csv')->streamedContent();
    expect($csv)->toContain('1801439850948198.24691356', 'Steel', 'USD');
    $this->get('http://statistics.localhost/material-statistics')->assertForbidden();
    $this->get('http://statistics.localhost/material-statistics/export')->assertSessionHasErrors('material_id');
});

it('measures material report latency memory and query growth on a disposable volume fixture', function () {
    $volume = (int) (getenv('WAVE7_VOLUME') ?: 0);
    if ($volume < 1) {
        $this->markTestSkipped('Set WAVE7_VOLUME for the isolated representative-volume check.');
    }
    $document = ($this->purchase)();
    app(TradeDocumentService::class)->save($this->user, $document->id, 1);
    $line = TradeLine::where('trade_document_id', $document->id)->sole();
    $movement = App\Models\Operational\StockMovement::findOrFail($line->stock_movement_id);
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    for ($start = 0; $start < $volume; $start += 200) {
        $movements = [];
        $lines = [];
        for ($i = $start; $i < min($volume, $start + 200); $i++) {
            $movementId = (string) Str::ulid();
            $movements[] = array_replace($movement->getAttributes(), ['id' => $movementId, 'request_key' => 'volume_'.$movementId]);
            $lines[] = array_replace($line->getAttributes(), ['id' => (string) Str::ulid(), 'stock_movement_id' => $movementId]);
        }
        // Raw inserts are fixture construction only, not an application posting path.
        $connection->table('stock_movements')->insert($movements);
        $connection->table('trade_lines')->insert($lines);
    }
    unset($movements, $lines);
    app(MaterialStatistics::class)->index($this->user, $this->filters);
    $samples = [];
    for ($i = 0; $i < 3; $i++) {
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage();
        $start = hrtime(true);
        $report = app(MaterialStatistics::class)->index($this->user, $this->filters);
        $samples[] = ['ms' => round((hrtime(true) - $start) / 1e6, 2),
            'peak_delta_bytes' => memory_get_peak_usage() - $memoryBefore, 'queries' => count($connection->getQueryLog())];
        $connection->disableQueryLog();
        expect($report['entries']->total())->toBe($volume + 1)->and($report['entries']->count())->toBe(25)
            ->and($report['summary']['USD']['purchase'])->toBe((string) Brick\Math\BigDecimal::of($line->total)->multipliedBy($volume + 1)->toScale(8))
            ->and($samples[$i]['queries'])->toBeLessThanOrEqual(6 + (int) ceil(($volume + 1) / 500));
    }
    fwrite(STDERR, '\nWAVE7_BENCHMARK '.json_encode(['driver' => $connection->getDriverName(), 'rows' => $volume + 1, 'samples' => $samples]).'\n');
});
