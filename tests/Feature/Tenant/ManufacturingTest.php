<?php

declare(strict_types=1);

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\ProductionLine;
use App\Models\Operational\ProductionRun;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Operational\Unit;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('manufacturing.localhost');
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
    $this->inventory = Inventory::create(['name' => 'Raw stock', 'is_active' => true]);
    $this->destination = Inventory::create(['name' => 'Finished goods', 'is_active' => true]);
    $this->raw = Material::create(['name' => 'Flour', 'is_active' => true]);
    $this->output = Material::create(['name' => 'Bread', 'is_active' => true]);
    $this->unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    foreach ([$this->raw, $this->output] as $material) {
        MaterialUnit::create(['material_id' => $material->id, 'unit_id' => $this->unit->id,
            'default_unit_id' => $this->unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    }
    $this->usd = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1', 'default_slot' => 1]);
    $this->usd->default_slot = 1;
    $this->usd->save();
    $this->eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '2']);
    $this->service = app(ManufacturingService::class);
    $this->recipeData = ['name' => 'Bread recipe', 'material_id' => $this->output->id, 'unit_id' => $this->unit->id, 'output_quantity' => '2',
        'request_key' => (string) Str::ulid(), 'components' => [['material_id' => $this->raw->id, 'inventory_id' => $this->inventory->id,
            'unit_id' => $this->unit->id, 'currency_id' => $this->eur->id, 'quantity' => '3', 'unit_cost' => '1.25']]];
    $this->recipe = $this->service->createRecipe($this->user, $this->recipeData);
    $this->draftData = ['recipe_id' => $this->recipe->id, 'inventory_id' => $this->destination->id,
        'currency_id' => $this->usd->id, 'quantity' => '4', 'request_key' => (string) Str::ulid()];
    $this->stock = function (string $kind = 'receipt', string $quantity = '20', bool $output = false): StockMovement {
        return app(PostStockMovement::class)->handle($this->user, ['kind' => $kind, 'quantity' => $quantity,
            'inventory_id' => $output ? $this->destination->id : $this->inventory->id, 'material_id' => $output ? $this->output->id : $this->raw->id,
            'unit_id' => $this->unit->id, 'reason' => 'Test stock', 'request_key' => (string) Str::ulid()]);
    };
    $this->base = 'http://manufacturing.localhost';
});

it('snapshots scaled consumption and converted costs while drafts stay stock neutral', function () {
    $run = $this->service->create($this->user, $this->draftData);
    expect($run->total_cost)->toBe('15.00000000')->and($run->unit_cost)->toBe('3.75000000')
        ->and($run->lines()->where('kind', 'consumption')->sole()->quantity)->toBe('6.00000000')
        ->and(StockMovement::count())->toBe(0)->and(StockBalance::count())->toBe(0);
    $this->eur->rate_to_default = '3';
    $this->eur->save();
    expect($run->fresh()->total_cost)->toBe('15.00000000');
    foreach (['/manufacturing', '/manufacturing/create', '/manufacturing/recipes/create', '/manufacturing/recipes/'.$this->recipe->id, '/manufacturing/'.$run->id] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    $this->get($this->base.'/manufacturing/'.$run->id)->assertOk()->assertSee('Stock shortages before posting')
        ->assertViewHas('shortages', fn ($shortages) => count($shortages) === 1
            && Brick\Math\BigDecimal::of($shortages[0]['required'])->isEqualTo(6)
            && $shortages[0]['available'] === '0'
            && $shortages[0]['unit'] === 'PC');
});

it('posts production atomically and retries without duplicating stock', function () {
    ($this->stock)();
    $run = $this->service->create($this->user, $this->draftData);
    $run = $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    expect($run->status)->toBe('posted')->and($run->version)->toBe(2)
        ->and(StockBalance::where('material_id', $this->raw->id)->sole()->quantity)->toBe('14')
        ->and(StockBalance::where('material_id', $this->output->id)->sole()->quantity)->toBe('4');
    $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    expect(StockMovement::count())->toBe(3);
});

it('rolls back all consumption when a later component has insufficient stock', function () {
    ($this->stock)();
    $second = Material::create(['name' => 'Salt', 'is_active' => true]);
    MaterialUnit::create(['material_id' => $second->id, 'unit_id' => $this->unit->id, 'default_unit_id' => $this->unit->id, 'rate_to_default' => '1', 'default_slot' => 1]);
    $data = $this->recipeData;
    $data['request_key'] = (string) Str::ulid();
    $data['components'][] = [...$data['components'][0], 'material_id' => $second->id];
    $recipe = $this->service->createRecipe($this->user, $data);
    $run = $this->service->create($this->user, [...$this->draftData, 'recipe_id' => $recipe->id]);
    expect(fn () => $this->service->change($this->user, $run->id, 'post', ['version' => 1]))->toThrow(ValidationException::class);
    expect(StockMovement::count())->toBe(1)->and(StockBalance::sole()->quantity)->toBe('20')
        ->and($run->fresh()->status)->toBe('draft')->and(ProductionLine::whereNotNull('stock_movement_id')->count())->toBe(0);
});

it('reverses an entire run and blocks standalone movement reversal', function () {
    ($this->stock)();
    $run = $this->service->create($this->user, $this->draftData);
    $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    $line = $run->lines()->where('kind', 'output')->sole();
    expect(fn () => app(PostStockMovement::class)->handle($this->user, ['reason' => 'Bypass', 'request_key' => (string) Str::ulid()], $line->stock_movement_id))->toThrow(ValidationException::class);
    $reversed = $this->service->change($this->user, $run->id, 'reverse', ['version' => 2, 'reason' => 'Wrong batch']);
    expect($reversed->status)->toBe('reversed')->and(StockBalance::where('material_id', $this->raw->id)->sole()->quantity)->toBe('20')
        ->and(StockBalance::where('material_id', $this->output->id)->sole()->quantity)->toBe('0');
    $this->service->change($this->user, $run->id, 'reverse', ['version' => 2, 'reason' => 'Wrong batch']);
    expect(StockMovement::count())->toBe(5);
    expect(fn () => app(PostStockMovement::class)->handle($this->user, ['reason' => 'Bypass', 'request_key' => (string) Str::ulid()], $line->fresh()->reversal_movement_id))->toThrow(ValidationException::class);
});

it('rejects reversal after output was consumed without returning inputs', function () {
    ($this->stock)();
    $run = $this->service->create($this->user, $this->draftData);
    $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    ($this->stock)('withdrawal', '1', true);
    expect(fn () => $this->service->change($this->user, $run->id, 'reverse', ['version' => 2, 'reason' => 'Wrong batch']))->toThrow(ValidationException::class);
    expect($run->fresh()->status)->toBe('posted')->and(StockMovement::count())->toBe(4)
        ->and(StockBalance::where('material_id', $this->raw->id)->sole()->quantity)->toBe('14');
});

it('protects stale drafts and conflicting retry keys', function () {
    ($this->stock)();
    $run = $this->service->create($this->user, $this->draftData);
    expect($this->service->create($this->user, $this->draftData)->id)->toBe($run->id)
        ->and($this->service->createRecipe($this->user, $this->recipeData)->id)->toBe($this->recipe->id);
    expect(fn () => $this->service->create($this->user, [...$this->draftData, 'quantity' => '5']))->toThrow(ValidationException::class);
    expect(fn () => $this->service->change($this->user, $run->id, 'post', ['version' => 7]))->toThrow(App\Exceptions\StaleRecordException::class);
    expect(StockMovement::count())->toBe(1);
});

it('requires manufacturing rights and selected database access even outside HTTP', function () {
    $run = $this->service->create($this->user, $this->draftData);
    $this->user->roles()->detach();
    expect(fn () => $this->service->change($this->user, $run->id, 'post', ['version' => 1]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->user->roles()->attach(Role::where('name', 'admin')->sole());
    $this->user->databases()->delete();
    expect(fn () => $this->service->show($this->user, $run->id))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('rejects foreign identifiers and self consumption while rounding fractional batches', function () {
    expect(fn () => $this->service->create($this->user, [...$this->draftData, 'inventory_id' => (string) Str::ulid()]))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $data = $this->recipeData;
    $data['request_key'] = (string) Str::ulid();
    $data['components'][0]['material_id'] = $this->output->id;
    expect(fn () => $this->service->createRecipe($this->user, $data))->toThrow(ValidationException::class);
    $recipe = $this->service->createRecipe($this->user, [...$this->recipeData, 'request_key' => (string) Str::ulid(), 'output_quantity' => '7']);
    $run = $this->service->create($this->user, [...$this->draftData, 'recipe_id' => $recipe->id, 'quantity' => '1']);
    expect($run->lines()->where('kind', 'consumption')->sole()->quantity)->toBe('0.42857143');
});

it('posts and reverses repeating fractional consumption using the same rounded snapshot', function () {
    ($this->stock)();
    $recipe = $this->service->createRecipe($this->user, [...$this->recipeData, 'request_key' => (string) Str::ulid(), 'output_quantity' => '15',
        'components' => [[...$this->recipeData['components'][0], 'quantity' => '10']],
    ]);
    $run = $this->service->create($this->user, [...$this->draftData, 'recipe_id' => $recipe->id, 'quantity' => '1']);
    expect($run->lines()->where('kind', 'consumption')->sole()->quantity)->toBe('0.66666667');
    $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    expect(StockBalance::where('material_id', $this->raw->id)->sole()->quantity)->toBe('19.33333333');
    $this->service->change($this->user, $run->id, 'reverse', ['version' => 2, 'reason' => 'Undo test']);
    expect(StockBalance::where('material_id', $this->raw->id)->sole()->quantity)->toBe('20');
    $this->get($this->base.'/manufacturing/'.$run->id)->assertOk()->assertSee('0.667')->assertDontSee('0.66666667');
});

it('rejects batches whose component consumption would round to zero', function () {
    $recipe = $this->service->createRecipe($this->user, [...$this->recipeData, 'request_key' => (string) Str::ulid(), 'output_quantity' => '999999999999',
        'components' => [[...$this->recipeData['components'][0], 'quantity' => '0.00000001']],
    ]);
    expect(fn () => $this->service->create($this->user, [...$this->draftData, 'recipe_id' => $recipe->id, 'quantity' => '0.00000001']))->toThrow(ValidationException::class);
    expect(ProductionRun::count())->toBe(0);
});

it('creates drafts and posts through permission protected tenant HTTP routes', function () {
    ($this->stock)();
    $this->post($this->base.'/manufacturing', $this->draftData)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openContext)();
    $run = ProductionRun::sole();
    $this->get($this->base.'/manufacturing/'.$run->id)->assertOk()->assertSee('Consumption and output')->assertSee('Cost snapshots');
    $this->get($this->base.'/manufacturing/recipes/'.$this->recipe->id)->assertOk()->assertSee('Components')->assertSee('Record maintenance');
    $this->post($this->base.'/manufacturing/'.$run->id.'/post', ['version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openContext)();
    expect($run->fresh()->status)->toBe('posted');
    $this->delete($this->base.'/manufacturing/'.$run->id, ['version' => 2])->assertSessionHasErrors('record');
});

it('archives unused recipes and protects manufacturing references', function () {
    expect(fn () => app(App\Services\Manufacturing\ManufacturingReferenceGuard::class)->archive($this->raw))->toThrow(ValidationException::class);
    $this->service->archiveRecipe($this->user, $this->recipe->id, 1);
    expect(ManufacturingRecipe::count())->toBe(0);
});

it('preserves complete production snapshots and movements when copying inventories', function () {
    ($this->stock)();
    $run = $this->service->create($this->user, $this->draftData);
    $this->service->change($this->user, $run->id, 'post', ['version' => 1]);
    $this->post($this->base.'/databases', ['name' => 'Manufacturing snapshot', 'driver' => 'sqlite', 'copy_source' => $this->database->id,
        'copy_mode' => 'include', 'copy_tables' => ['inventories']])->assertRedirect()->assertSessionHasNoErrors();
    $copy = $this->tenant->operationalDatabases()->where('name', 'Manufacturing snapshot')->sole();
    app(TenantConnectionManager::class)->initialize($copy);
    expect(ProductionRun::findOrFail($run->id)->total_cost)->toBe('15.00000000')
        ->and(ProductionLine::count())->toBe(2)->and(ManufacturingRecipe::count())->toBe(1)->and(StockMovement::count())->toBe(3)
        ->and(StockBalance::where('material_id', $this->output->id)->sole()->quantity)->toBe('4');
});

it('streams safe cost exports and rejects forged snapshot attributes', function () {
    $run = $this->service->create($this->user, [...$this->draftData, 'reference' => '=FORMULA()', 'total_cost' => '0', 'status' => 'posted']);
    expect($run->status)->toBe('draft')->and($run->total_cost)->toBe('15.00000000');
    $response = $this->get($this->base.'/manufacturing/export')->assertOk();
    expect($response->streamedContent())->toContain("'=FORMULA()")->toContain('15.00000000');
    ($this->openContext)();
    expect(fn () => $run->update(['total_cost' => '1']))->toThrow(LogicException::class);
});

it('keeps recipe and production searches separate and exports only matching runs', function () {
    ($this->stock)();
    $posted = $this->service->create($this->user, [...$this->draftData, 'reference' => 'POSTED-RUN']);
    $this->service->change($this->user, $posted->id, 'post', ['version' => 1]);
    $this->service->create($this->user, [...$this->draftData, 'reference' => 'DRAFT-RUN', 'request_key' => (string) Str::ulid()]);

    $this->get($this->base.'/manufacturing?tab=runs&status=posted&search=Bread')->assertOk()
        ->assertSee('POSTED-RUN')->assertDontSee('DRAFT-RUN')->assertSee('ui-table-stacked', false);
    $this->get($this->base.'/manufacturing?tab=recipes&search=Bread')->assertOk()
        ->assertSee('Bread recipe')->assertDontSee('POSTED-RUN')->assertDontSee('Export matching CSV');
    $this->get($this->base.'/manufacturing?recipes_page=1')->assertOk()->assertViewHas('tab', 'recipes');
    $this->get($this->base.'/manufacturing?tab=recipes&search=missing')->assertOk()->assertSee('No results match these filters.');
    $response = $this->get($this->base.'/manufacturing/export?status=posted&search=Bread')->assertOk();
    expect($response->streamedContent())->toContain('POSTED-RUN')->not->toContain('DRAFT-RUN');
    $this->get($this->base.'/manufacturing/recipes/create')->assertOk()->assertSee('ui-line-editor', false);
});

it('keeps production detail queries stable as the component count grows', function () {
    $run = $this->service->create($this->user, $this->draftData);
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    $connection->enableQueryLog();
    $this->service->show($this->user, $run->id);
    $small = count($connection->getQueryLog());
    $connection->disableQueryLog();
    $data = $this->recipeData;
    $data['request_key'] = (string) Str::ulid();
    $data['components'] = array_fill(0, 20, $data['components'][0]);
    $recipe = $this->service->createRecipe($this->user, $data);
    $large = $this->service->create($this->user, [...$this->draftData, 'recipe_id' => $recipe->id, 'request_key' => (string) Str::ulid()]);
    $connection->flushQueryLog();
    $connection->enableQueryLog();
    $this->service->show($this->user, $large->id);
    expect(count($connection->getQueryLog()))->toBe($small);
    $connection->disableQueryLog();
});
