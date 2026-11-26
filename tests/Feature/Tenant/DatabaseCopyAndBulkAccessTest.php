<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Models\Operational\Currency;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Unit;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Database\DatabaseMigrator;
use App\Services\Database\TenantConnectionManager;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('copy.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->admin = create_tenant_user('admin@copy.test');
    $this->admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $this->source = create_operational_database($this->tenant);
    app(DatabaseMigrator::class)->migrate($this->source);
    grant_operational_database_access($this->admin, $this->source);
    $this->actingAs($this->admin, 'tenant');
});

it('creates a schema-only database with no sample data and ignores stale copy selections', function () {
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Empty', 'copy_mode' => 'empty',
        'copy_source' => 'stale-source', 'copy_tables' => ['invalid-stale-table']])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Empty')->firstOrFail();
    app(TenantConnectionManager::class)->initialize($target);
    expect(DB::connection('operational')->getSchemaBuilder()->hasTable('materials'))->toBeTrue()
        ->and(DB::connection('operational')->table('materials')->count())->toBe(0)
        ->and($this->admin->canAccessDatabase($target))->toBeTrue();
});

it('does not copy private notes or their notification transport into a business database', function () {
    App\Models\Operational\PersonalNote::create(['name' => 'Test note', 'description' => 'Private note', 'reminder_date' => '2026-11-26', 'created_by_user_id' => $this->admin->id]);
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Business copy', 'copy_mode' => 'exclude',
        'copy_source' => $this->source->id, 'copy_tables' => []])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Business copy')->firstOrFail();
    app(TenantConnectionManager::class)->initialize($target);
    expect(App\Models\Operational\PersonalNote::count())->toBe(0)
        ->and(App\Models\Operational\NotificationEvent::count())->toBe(0)
        ->and(DB::connection('operational')->table('inbox_notifications')->count())->toBe(0);
    app(TenantConnectionManager::class)->initialize($this->source);
    expect(App\Models\Operational\PersonalNote::count())->toBe(1);
});

it('copies dependent tables atomically and rejects undeclared relationships', function (string $scenario) {
    $target = create_operational_database($this->tenant, ['is_default' => false]);
    $unitId = (string) Str::ulid();
    $materialId = (string) Str::ulid();
    foreach ([$this->source, $target] as $database) {
        app(TenantConnectionManager::class)->initialize($database);
        $schema = DB::connection('operational')->getSchemaBuilder();
        $schema->create('copy_test_units', function (Illuminate\Database\Schema\Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name');
        });
        $schema->table('materials', function (Illuminate\Database\Schema\Blueprint $table): void {
            $table->foreignUlid('unit_id')->nullable()->constrained('copy_test_units');
        });
        if ($database->is($this->source)) {
            DB::connection('operational')->table('copy_test_units')->insert(['id' => $unitId, 'name' => 'Piece']);
            DB::connection('operational')->table('materials')->insert(['id' => $materialId, 'name' => 'Dependent material', 'unit_id' => $unitId, 'version' => 3]);
        }
    }
    config(['operational-copy.tables' => [
        'materials' => ['label' => 'Materials', 'requires' => $scenario !== 'undeclared' ? ['copy_test_units'] : []],
        'copy_test_units' => ['label' => 'Units', 'requires' => []],
    ]]);
    $target->update(['status' => DatabaseStatus::PROVISIONING]);
    $copy = app(App\Services\Database\OperationalDatabaseCopy::class);
    if ($scenario === 'insert-failure') {
        DB::connection('operational')->unprepared("CREATE TRIGGER reject_material_copy BEFORE INSERT ON materials BEGIN SELECT RAISE(ABORT, 'Injected dependent insert failure'); END");
        expect(fn () => $copy->copy($this->source, $target, ['materials']))
            ->toThrow(Illuminate\Database\QueryException::class);
        expect(DB::connection('operational')->table('copy_test_units')->count())->toBe(0)
            ->and(DB::connection('operational')->table('materials')->count())->toBe(0);
    } elseif ($scenario === 'undeclared') {
        expect(fn () => $copy->copy($this->source, $target, ['materials', 'copy_test_units']))
            ->toThrow(Illuminate\Validation\ValidationException::class);
        expect(DB::connection('operational')->table('copy_test_units')->count())->toBe(0)
            ->and(DB::connection('operational')->table('materials')->count())->toBe(0);
    } else {
        expect($copy->copy($this->source, $target, ['materials']))->toBe(['copy_test_units' => 1, 'materials' => 1]);
        expect(DB::connection('operational')->table('materials')->sole()->unit_id)->toBe($unitId)
            ->and(DB::connection('operational')->table('copy_test_units')->sole()->id)->toBe($unitId);
    }
    expect(config('database.connections.copy_source'))->toBeNull()
        ->and(config('database.connections.copy_destination'))->toBeNull();
})->with(['declared', 'undeclared', 'insert-failure']);

it('copies all supported tables except exclusions without dropping schema or changing the source', function (array $excluded, int $expected) {
    DB::connection('operational')->table('materials')->insert(['id' => (string) Str::ulid(), 'name' => 'Original', 'version' => 0]);
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Excluded', 'copy_mode' => 'exclude',
        'copy_source' => $this->source->id, 'copy_tables' => $excluded])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Excluded')->firstOrFail();
    app(TenantConnectionManager::class)->initialize($target);
    expect(DB::connection('operational')->getSchemaBuilder()->hasTable('materials'))->toBeTrue()
        ->and(DB::connection('operational')->table('materials')->count())->toBe($expected);
    app(TenantConnectionManager::class)->initialize($this->source);
    expect(DB::connection('operational')->table('materials')->count())->toBe(1);
})->with([[[], 1], [['material_books', 'material_book_material', 'material_price_cards', 'partner_cash_entries', 'partners', 'partner_details', 'partner_partner_type', 'materials', 'material_units', 'stock_balances', 'stock_movements', 'inventories', 'cashiers', 'cash_postings', 'trade_documents', 'trade_lines', 'trade_bills', 'trade_returns', 'trade_return_lines', 'trade_settlements', 'trade_credit_applications', 'trade_settlement_reversals', 'customer_requests', 'customer_request_lines', 'manufacturing_recipes', 'manufacturing_components', 'production_runs', 'production_lines', 'capitals', 'accounting_entries'], 0]]);

it('requires a source for copy modes and a nonempty selection for include mode', function () {
    foreach (['include', 'exclude'] as $mode) {
        $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'copy_mode' => $mode])->assertSessionHasErrors('copy_source');
    }
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'copy_mode' => 'include',
        'copy_source' => $this->source->id, 'copy_tables' => []])->assertSessionHasErrors('copy_tables');
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'copy_mode' => 'exclude',
        'copy_source' => $this->source->id, 'copy_tables' => ['users']])->assertSessionHasErrors('copy_tables.0');
});

it('copies exact material rows including archived records without seeding sample data', function () {
    $row = ['id' => (string) Str::ulid(), 'name' => 'Archived source', 'description' => 'Exact copy',
        'created_by_user_id' => $this->admin->id, 'version' => 7, 'type' => 'manufactured', 'is_active' => 0, 'parent_id' => null,
        'created_at' => '2025-01-01 12:00:00', 'updated_at' => '2025-02-01 12:00:00', 'deleted_at' => '2025-03-01 12:00:00'];
    DB::connection('operational')->table('materials')->insert($row);
    $currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $mapping = MaterialUnit::create(['material_id' => $row['id'], 'unit_id' => $unit->id,
        'default_unit_id' => $unit->id, 'default_slot' => 1, 'rate_to_default' => '1']);
    App\Models\Operational\MaterialPriceCard::create(['material_id' => $row['id'], 'name' => 'Retail', 'price' => '4.25', 'currency_id' => $currency->id, 'unit_id' => $unit->id, 'is_active' => true]);
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Copied',
        'copy_source' => $this->source->id, 'copy_tables' => ['materials']])->assertRedirect()->assertSessionHasNoErrors();
    $destination = $this->tenant->operationalDatabases()->where('name', 'Copied')->firstOrFail();
    app(TenantConnectionManager::class)->initialize($destination);
    expect((array) DB::connection('operational')->table('materials')->sole())->toEqual($row)
        ->and(App\Models\Operational\MaterialPriceCard::sole()->price)->toBe('4.25')
        ->and(App\Models\Operational\MaterialPriceCard::sole()->currency_id)->toBe($currency->id)
        ->and($this->admin->canAccessDatabase($destination))->toBeTrue()
        ->and(ActivityLog::where('action_type', 'database_created')->sole()->new_values['tables'])
        ->toEqual(['materials' => 1, 'units' => 1, 'currencies' => 1, 'material_units' => 1, 'material_books' => 0, 'material_book_material' => 0, 'material_price_cards' => 1]);
    expect(config('database.connections.copy_source'))->toBeNull();
});

it('grants all active users across multiple pages and excludes suspended and deleted users', function () {
    User::factory()->count(52)->create();
    $suspended = User::factory()->create(['is_active' => false]);
    $deleted = User::factory()->create();
    $deleted->delete();
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Everyone', 'grant_mode' => 'all'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $destination = $this->tenant->operationalDatabases()->where('name', 'Everyone')->firstOrFail();
    expect(UserDatabaseAccess::where('tenant_database_id', $destination->id)->count())->toBe(53)
        ->and($suspended->canAccessDatabase($destination))->toBeFalse()
        ->and($deleted->canAccessDatabase($destination))->toBeFalse();
});

it('copies grants once and preserves existing recipients during repeated bulk additions', function () {
    $reader = create_tenant_user('reader@copy.test');
    grant_operational_database_access($reader, $this->source);
    $target = create_operational_database($this->tenant);
    $url = 'http://copy.localhost/databases/'.$target->id.'/access';
    foreach ([1, 2] as $attempt) {
        $this->put($url, ['grant_mode' => 'copy', 'grant_source' => $this->source->id])->assertRedirect()->assertSessionHasNoErrors();
    }
    UserDatabaseAccess::where('tenant_database_id', $this->source->id)->where('user_id', $reader->id)->delete();
    expect($reader->canAccessDatabase($target))->toBeTrue()
        ->and(UserDatabaseAccess::where('tenant_database_id', $target->id)->count())->toBe(2);
});

it('rejects foreign sources unsupported tables and sources without an explicit grant', function () {
    $foreign = create_operational_database(create_tenant_with_domain('foreign.localhost'));
    $payload = ['driver' => 'sqlite', 'name' => 'Rejected', 'copy_tables' => ['materials']];
    $this->post('http://copy.localhost/databases', $payload + ['copy_source' => $foreign->id])->assertSessionHasErrors('copy_source');
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'copy_source' => $this->source->id, 'copy_tables' => ['users']])->assertSessionHasErrors('copy_tables.0');
    UserDatabaseAccess::where('tenant_database_id', $this->source->id)->delete();
    $this->post('http://copy.localhost/databases', $payload + ['copy_source' => $this->source->id])->assertForbidden();
    expect($this->tenant->operationalDatabases()->where('name', 'Rejected')->exists())->toBeFalse();
});

it('cleans an incompatible copy without changing the default or grants', function () {
    $this->tenant->promoteDefaultOperationalDatabase($this->source);
    DB::connection('operational')->getSchemaBuilder()->drop('materials');
    $beforeFiles = glob(tenants_storage_path((string) $this->tenant->id).'/*.sqlite');
    $beforeGrants = UserDatabaseAccess::count();
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Broken', 'is_default' => true,
        'copy_source' => $this->source->id, 'copy_tables' => ['materials'], 'grant_mode' => 'all'])->assertSessionHasErrors('copy_source');
    expect($this->source->fresh()->is_default)->toBeTrue()
        ->and($this->tenant->operationalDatabases()->where('name', 'Broken')->exists())->toBeFalse()
        ->and(UserDatabaseAccess::count())->toBe($beforeGrants)
        ->and(glob(tenants_storage_path((string) $this->tenant->id).'/*.sqlite'))->toBe($beforeFiles);
});

it('rejects bulk grants to suspended destinations and inactive selected users', function () {
    $inactive = User::factory()->create(['is_active' => false]);
    $url = 'http://copy.localhost/databases/'.$this->source->id.'/access';
    $this->put($url, ['grant_mode' => 'selected', 'grant_users' => [$inactive->id]])->assertSessionHasErrors('grant_users');
    $this->source->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->put($url, ['grant_mode' => 'all'])->assertSessionHasErrors('grant_mode');
});

it('rolls back copied data grants and default promotion when the copied size exceeds the plan', function () {
    $this->tenant->promoteDefaultOperationalDatabase($this->source);
    DB::connection('operational')->table('materials')->insert([
        'id' => (string) Str::ulid(), 'name' => 'Large material', 'description' => str_repeat('x', 300000),
        'version' => 0,
    ]);
    app(TenantConnectionManager::class)->refreshSize($this->source);
    $this->tenant->currentPlan()->update(['limits_json' => [
        'max_operational_databases' => 10,
        'max_total_database_size_mb' => ($this->source->fresh()->size_bytes / 1_048_576) * 1.1,
    ]]);
    $grants = UserDatabaseAccess::count();
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Too large', 'is_default' => true,
        'copy_source' => $this->source->id, 'copy_tables' => ['materials'], 'grant_mode' => 'all'])->assertSessionHasErrors('database');
    expect($this->source->fresh()->is_default)->toBeTrue()
        ->and(UserDatabaseAccess::count())->toBe($grants)
        ->and($this->tenant->operationalDatabases()->where('name', 'Too large')->exists())->toBeFalse()
        ->and(ActivityLog::where('action_type', 'database_creation_failed')->count())->toBe(1);
});

it('rolls back copied data if grant writing fails', function () {
    $this->tenant->promoteDefaultOperationalDatabase($this->source);
    $grants = UserDatabaseAccess::count();
    UserDatabaseAccess::creating(function ($grant): void {
        if ($grant->tenant_database_id !== $this->source->id) {
            throw new App\Exceptions\TenantException('Injected grant failure');
        }
    });
    $this->post('http://copy.localhost/databases', ['driver' => 'sqlite', 'name' => 'Grant failure', 'is_default' => true,
        'copy_source' => $this->source->id, 'copy_tables' => ['materials']])->assertSessionHasErrors('database');
    expect($this->source->fresh()->is_default)->toBeTrue()
        ->and(UserDatabaseAccess::count())->toBe($grants)
        ->and($this->tenant->operationalDatabases()->where('name', 'Grant failure')->exists())->toBeFalse();
});
