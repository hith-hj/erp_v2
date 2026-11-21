<?php

declare(strict_types=1);

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('stock.localhost');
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
    $this->base = 'http://stock.localhost';
});

it('renders inventory stock and movement entry screens with configured units', function () {
    foreach (['/inventories', '/inventories/create', '/inventories/'.$this->source->id,
        '/inventories/'.$this->source->id.'/edit', '/stock/create?material_id='.$this->material->id] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    $this->get($this->base.'/stock/create?material_id='.$this->material->id)->assertSee('Box')->assertSee('Piece');
});

it('normalizes stock exactly and makes identical retries idempotent', function () {
    $payload = ($this->movement)();
    $this->post($this->base.'/stock', $payload)->assertRedirect($this->base.'/inventories/'.$this->source->id.'?tab=movements&section=movements')->assertSessionHasNoErrors();
    $this->post($this->base.'/stock', $payload)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(StockBalance::sole()->quantity)->toBe('1.2125')->and(StockMovement::count())->toBe(1);
    $movement = StockMovement::sole();
    expect($movement->entered_quantity)->toBe('0.1')->and($movement->conversion_rate)->toBe('12.12500000')
        ->and($movement->default_unit_id)->toBe($this->piece->id)->and($movement->quantity)->toBe('1.2125');
    $this->post($this->base.'/stock', array_replace($payload, ['quantity' => '2']))->assertSessionHasErrors('request_key');
    $this->get($this->base.'/inventories/'.$this->source->id.'?tab=movements')->assertOk()->assertSee('1.213');
});

it('transfers and reverses stock atomically without changing the original movement', function () {
    $this->post($this->base.'/stock', ($this->movement)(['quantity' => '2']))->assertSessionHasNoErrors();
    $this->post($this->base.'/stock', ($this->movement)(['kind' => 'transfer', 'quantity' => '1', 'destination_id' => $this->destination->id]))->assertSessionHasNoErrors();
    ($this->openStockContext)();
    $transfer = StockMovement::where('kind', 'transfer')->sole();
    expect(StockBalance::where('inventory_id', $this->source->id)->sole()->quantity)->toBe('12.125')
        ->and(StockBalance::where('inventory_id', $this->destination->id)->sole()->quantity)->toBe('12.125');
    $payload = ['reason' => 'Wrong destination', 'request_key' => (string) Str::ulid()];
    $this->post($this->base.'/stock/'.$transfer->id.'/reverse', $payload)->assertSessionHasNoErrors();
    $this->post($this->base.'/stock/'.$transfer->id.'/reverse', $payload)->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(StockBalance::where('inventory_id', $this->source->id)->sole()->quantity)->toBe('24.25')
        ->and(StockBalance::where('inventory_id', $this->destination->id)->sole()->quantity)->toBe('0')
        ->and($transfer->fresh()->kind)->toBe('transfer')->and(StockMovement::count())->toBe(3);
    $this->post($this->base.'/stock/'.$transfer->id.'/reverse', ['reason' => 'Again', 'request_key' => (string) Str::ulid()])->assertSessionHasErrors('record');
    ($this->openStockContext)();
    expect(fn () => $transfer->update(['reason' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $transfer->delete())->toThrow(LogicException::class);
});

it('rejects withdrawals transfers and reversals that would create negative stock', function () {
    $this->post($this->base.'/stock', ($this->movement)(['kind' => 'withdrawal']))->assertSessionHasErrors('quantity');
    $this->post($this->base.'/stock', ($this->movement)(['kind' => 'transfer', 'destination_id' => $this->destination->id]))->assertSessionHasErrors('quantity');
    $this->post($this->base.'/stock', ($this->movement)())->assertSessionHasNoErrors();
    ($this->openStockContext)();
    $receipt = StockMovement::sole();
    $this->post($this->base.'/stock', ($this->movement)(['kind' => 'withdrawal']))->assertSessionHasNoErrors();
    $this->post($this->base.'/stock/'.$receipt->id.'/reverse', ['reason' => 'Reverse consumed receipt', 'request_key' => (string) Str::ulid()])->assertSessionHasErrors('quantity');
    ($this->openStockContext)();
    expect(StockMovement::count())->toBe(2)->and(StockBalance::sole()->quantity)->toBe('0');
});

it('rolls both transfer balances back if writing movement history fails', function () {
    app(PostStockMovement::class)->handle($this->user, ($this->movement)(['quantity' => '2']));
    StockMovement::creating(fn () => throw new RuntimeException('Injected movement failure'));
    expect(fn () => app(PostStockMovement::class)->handle($this->user, ($this->movement)(['kind' => 'transfer', 'destination_id' => $this->destination->id])))
        ->toThrow(RuntimeException::class, 'Injected movement failure');
    expect(StockBalance::sole()->quantity)->toBe('24.25')->and(StockMovement::count())->toBe(1);
});

it('requires the specific movement permission on HTTP and direct action calls', function () {
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'stock.receipt')->sole());
    $this->post($this->base.'/stock', ($this->movement)())->assertSessionHasNoErrors();
    $this->post($this->base.'/stock', ($this->movement)(['kind' => 'withdrawal']))->assertForbidden();
    ($this->openStockContext)();
    expect(fn () => app(PostStockMovement::class)->handle($this->user, ($this->movement)(['kind' => 'transfer', 'destination_id' => $this->destination->id])))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->get($this->base.'/inventories/'.$this->source->id.'?tab=movements')->assertOk()->assertSee('Receive stock')->assertDontSee('Withdraw stock')->assertDontSee('Reverse movement');
});

it('rejects unconfigured units suspended catalogues and foreign inventory identifiers', function () {
    $unit = Unit::create(['name' => 'Unconfigured', 'code' => 'BAD']);
    $this->post($this->base.'/stock', ($this->movement)(['unit_id' => $unit->id]))->assertSessionHasErrors('unit_id');
    $this->post($this->base.'/stock', ($this->movement)(['inventory_id' => (string) Str::ulid()]))->assertSessionHasErrors('inventory_id');
    ($this->openStockContext)();
    $this->source->update(['is_active' => false]);
    $this->post($this->base.'/stock', ($this->movement)())->assertSessionHasErrors('inventory_id');
    ($this->openStockContext)();
    expect(StockMovement::count())->toBe(0)->and(StockBalance::count())->toBe(0);
});

it('assigns and removes only zero-stock materials through mutation endpoints', function () {
    $url = $this->base.'/inventories/'.$this->source->id.'/materials';
    $this->post($url, ['material_id' => $this->material->id])->assertSessionHasNoErrors();
    $this->delete($url.'/'.$this->material->id)->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(StockBalance::count())->toBe(0)->and(StockBalance::withTrashed()->count())->toBe(1);
    $this->post($this->base.'/stock', ($this->movement)())->assertSessionHasNoErrors();
    $this->delete($url.'/'.$this->material->id)->assertSessionHasErrors('record');
    $this->get($url.'/'.$this->material->id)->assertStatus(405);
});

it('versions inventory edits and protects default and historically used inventories', function () {
    $this->post($this->base.'/inventories', ['name' => 'Default location', 'is_active' => true])->assertSessionHasNoErrors();
    ($this->openStockContext)();
    $default = Inventory::where('name', 'Default location')->sole();
    expect($default->is_default)->toBeTrue();
    $this->put($this->base.'/inventories/'.$default->id, ['name' => 'Default location', 'is_active' => false, 'version' => $default->version])->assertSessionHasErrors('is_active');
    $this->patch($this->base.'/inventories/'.$this->source->id.'/set-default', ['version' => $this->source->version])->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect($this->source->fresh()->is_default)->toBeTrue()->and($default->fresh()->is_default)->toBeFalse();
    $payload = ['name' => 'Renamed', 'is_active' => true, 'version' => $default->fresh()->version];
    $this->put($this->base.'/inventories/'.$default->id, $payload)->assertSessionHasNoErrors();
    $this->put($this->base.'/inventories/'.$default->id, $payload)->assertStatus(409);
    $this->delete($this->base.'/inventories/'.$this->source->id, ['version' => $this->source->fresh()->version])->assertSessionHasErrors('record');
});

it('extends materials with types parents and optimistic updates without permitting cycles', function () {
    $service = app(App\Services\Materials\MaterialService::class);
    $child = $service->save($this->user, ['name' => 'Assembly', 'type' => 'manufactured', 'parent_id' => $this->material->id]);
    expect($child->type)->toBe('manufactured')->and($child->parent_id)->toBe($this->material->id);
    $this->put($this->base.'/materials/'.$this->material->id, ['name' => 'Steel', 'parent_id' => $child->id, 'version' => $this->material->version])->assertSessionHasErrors('parent_id');
    $this->put($this->base.'/materials/'.$child->id, ['name' => 'Updated', 'version' => $child->version])->assertSessionHasNoErrors();
    $this->put($this->base.'/materials/'.$child->id, ['name' => 'Stale', 'version' => $child->version])->assertStatus(409);
    $this->delete($this->base.'/materials/'.$this->material->id, ['version' => $this->material->version])->assertSessionHasErrors('record');
});

it('browses material branches and reveals ancestors of a matching material', function () {
    $root = $this->material;
    $child = Material::create(['name' => 'Rolled sheets', 'parent_id' => $root->id]);
    $leaf = Material::create(['name' => 'Thin gauge', 'parent_id' => $child->id]);
    Material::create(['name' => 'Copper wire']);
    $url = $this->base.'/materials';

    $this->get($url)->assertOk()->assertSee('Copper wire')->assertSee('Rolled sheets');
    $tree = $this->get($url.'?view=tree')->assertOk()
        ->assertSee('aria-expanded="false"', false)->assertSee('aria-label="Expand Steel"', false)
        ->assertSee('x-on:input="filter($event.target.value)"', false)
        ->assertSee('type="button" x-on:click="toggleBranch(', false)
        ->assertSee('Rolled sheets');
    $tree->assertSee('id="material-children-'.$root->id.'" x-show="isOpen(', false);
    $this->get($url.'?view=tree&branch='.$child->id)->assertOk()
        ->assertSee('Collapse Steel')->assertSee('Collapse Rolled sheets')->assertSee('Thin gauge');
    $this->get($url.'?view=tree&search=THIN')->assertOk()
        ->assertSee('value="THIN"', false)
        ->assertSee('data-material-id="'.$child->id.'" data-material-parent="'.$root->id.'"', false)
        ->assertSee('data-material-id="'.$leaf->id.'" data-material-parent="'.$child->id.'"', false)
        ->assertSee($url.'/'.$leaf->id);
});

it('creates children and moves branches while enforcing permissions and record versions', function () {
    $root = $this->material;
    $destination = Material::create(['name' => 'New parent']);
    $url = $this->base.'/materials';
    $tree = $url.'?view=tree';

    $create = $url.'/create?parent_id='.$root->id.'&view=tree';
    $this->get($create.'&parent_search=nothing')->assertOk()->assertSee('value="'.$root->id.'" selected', false);
    $this->post($url, ['name' => 'Child assembly', 'parent_id' => $root->id, 'view' => 'tree'])
        ->assertRedirect($tree.'&branch='.$root->id)->assertSessionHasNoErrors();

    ($this->openStockContext)();
    $child = Material::where('name', 'Child assembly')->sole();
    $leaf = Material::create(['name' => 'Leaf', 'parent_id' => $child->id]);
    $move = $url.'/'.$child->id.'/move';
    $this->get($move)->assertOk()->assertSee('Move to root');
    $this->from($move)->patch($move, ['parent_id' => $leaf->id, 'version' => $child->version])
        ->assertRedirect($move)->assertSessionHasErrors('parent_id');
    $this->patch($move, ['parent_id' => $destination->id, 'version' => $child->version, 'name' => 'Ignore this field'])
        ->assertRedirect($tree.'&branch='.$destination->id)->assertSessionHasNoErrors();
    $this->patch($move, ['parent_id' => '', 'version' => $child->version])->assertStatus(409);

    ($this->openStockContext)();
    expect($child->fresh()->parent_id)->toBe($destination->id)
        ->and($child->fresh()->name)->toBe('Child assembly')
        ->and($leaf->fresh()->parent_id)->toBe($child->id);
    $this->patch($move, ['parent_id' => '', 'version' => $child->fresh()->version])->assertRedirect($tree);

    ($this->openStockContext)();
    expect($child->fresh()->parent_id)->toBeNull();
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'materials.view')->sole());
    $this->user->unsetRelations();
    $this->get($tree)->assertOk()->assertDontSee('Create child')->assertDontSee($move);
    $this->get($move)->assertForbidden();
    $this->patch($move, ['parent_id' => $root->id, 'version' => 1])->assertForbidden();
});

it('preserves sixteen fractional digits in normalized stock', function () {
    MaterialUnit::where('unit_id', $this->box->id)->firstOrFail()->update(['rate_to_default' => '0.00000001']);
    $this->post($this->base.'/stock', ($this->movement)(['quantity' => '0.00000001']))->assertSessionHasNoErrors();
    ($this->openStockContext)();
    expect(StockBalance::sole()->quantity)->toBe('0.0000000000000001')->and(StockMovement::sole()->quantity)->toBe('0.0000000000000001');
});

it('copies inventory balances and their complete movement and conversion history', function () {
    $receipt = app(PostStockMovement::class)->handle($this->user, ($this->movement)());
    app(PostStockMovement::class)->handle($this->user, ['reason' => 'Reverse for copy check', 'request_key' => (string) Str::ulid()], $receipt->id);
    $this->post($this->base.'/databases', ['name' => 'Stock snapshot', 'driver' => 'sqlite',
        'copy_source' => $this->database->id, 'copy_mode' => 'include', 'copy_tables' => ['inventories']])->assertRedirect()->assertSessionHasNoErrors();
    $destination = $this->tenant->operationalDatabases()->where('name', 'Stock snapshot')->sole();
    app(TenantConnectionManager::class)->initialize($destination);
    expect(StockMovement::count())->toBe(2)->and(StockBalance::sole()->quantity)->toBe('0')
        ->and(MaterialUnit::count())->toBe(2)->and(StockMovement::where('reverses_id', $receipt->id)->count())->toBe(1);
});

it('keeps movement list query counts stable as the page fills', function () {
    app(PostStockMovement::class)->handle($this->user, ($this->movement)());
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    $connection->enableQueryLog();
    app(App\Services\Inventory\StockService::class)->index($this->user, [])['movements']->items();
    $baseline = count($connection->getQueryLog());
    $connection->disableQueryLog();
    for ($row = 0; $row < 24; $row++) {
        app(PostStockMovement::class)->handle($this->user, ($this->movement)());
    }
    $connection->flushQueryLog();
    $connection->enableQueryLog();
    $page = app(App\Services\Inventory\StockService::class)->index($this->user, [])['movements'];
    foreach ($page as $movement) {
        $movement->material->name;
        $movement->inventory->name;
        $movement->unit->code;
        $movement->defaultUnit->code;
        $movement->reversal?->id;
    }
    expect($page->count())->toBe(25)->and(count($connection->getQueryLog()))->toBeLessThanOrEqual($baseline + 1);
    $connection->disableQueryLog();
});

it('does not resolve stock identifiers in another operational database or bypass database grants', function () {
    $foreignDatabase = create_operational_database($this->tenant, ['is_default' => false]);
    $foreignInventory = Inventory::create(['name' => 'Foreign inventory', 'is_active' => true]);
    ($this->openStockContext)();
    $this->post($this->base.'/stock', ($this->movement)(['inventory_id' => $foreignInventory->id]))->assertSessionHasErrors('inventory_id');
    ($this->openStockContext)();
    App\Models\Primary\UserDatabaseAccess::where('user_id', $this->user->id)->delete();
    expect(fn () => app(PostStockMovement::class)->handle($this->user, ($this->movement)()))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(StockMovement::count())->toBe(0);
});

it('prevents archival or material type changes from erasing stock history', function () {
    $receipt = app(PostStockMovement::class)->handle($this->user, ($this->movement)());
    app(PostStockMovement::class)->handle($this->user, ['reason' => 'Back to zero', 'request_key' => (string) Str::ulid()], $receipt->id);
    $this->delete($this->base.'/inventories/'.$this->source->id, ['version' => $this->source->version])->assertSessionHasErrors('record');
    $this->delete($this->base.'/materials/'.$this->material->id, ['version' => $this->material->version])->assertSessionHasErrors('record');
    $this->put($this->base.'/materials/'.$this->material->id, ['name' => 'Steel', 'type' => 'manufactured', 'version' => $this->material->version])->assertSessionHasErrors('type');
    ($this->openStockContext)();
    expect(StockMovement::count())->toBe(2)->and(StockBalance::sole()->quantity)->toBe('0');
});

it('scopes inventory history to the opened location including incoming transfers', function () {
    app(PostStockMovement::class)->handle($this->user, ($this->movement)(['quantity' => '2', 'reason' => 'Source receipt only']));
    app(PostStockMovement::class)->handle($this->user, ($this->movement)(['kind' => 'transfer', 'quantity' => '1', 'destination_id' => $this->destination->id, 'reason' => 'Incoming warehouse transfer']));
    $this->get($this->base.'/inventories/'.$this->destination->id.'?tab=movements&inventory_id='.$this->source->id)
        ->assertOk()->assertSee('Incoming warehouse transfer')->assertDontSee('Source receipt only');
    $this->get($this->base.'/stock')->assertRedirect($this->base.'/inventories');
});

it('lets stock readers open inventory history without granting balance access', function () {
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'stock.view')->sole());
    $this->get($this->base.'/inventories')->assertOk()->assertSee('Main warehouse');
    $this->get($this->base.'/inventories/'.$this->source->id)->assertOk()->assertDontSee('Stock balances');
    $this->get($this->base.'/inventories/'.$this->source->id.'?tab=balances')->assertForbidden();
});
