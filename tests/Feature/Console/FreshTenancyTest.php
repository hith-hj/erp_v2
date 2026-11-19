<?php

declare(strict_types=1);

use App\Enums\DatabaseType;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('reset-fixture.localhost');
    $this->primary = create_tenant_sqlite_database($this->tenant, DatabaseType::PRIMARY);
    $this->operational = create_operational_database($this->tenant);
});

it('requires confirmation and refuses production resets even with force', function () {
    $this->artisan('tenancy:fresh')->assertExitCode(2);
    app()->instance('env', 'production');
    $this->artisan('tenancy:fresh', ['--force' => true])->assertFailed();
    expect($this->tenant->fresh())->not->toBeNull()->and(is_file($this->primary->path))->toBeTrue();
});

it('previews cleanup and rebuild without changing registry rows or database files', function () {
    $before = $this->tenant->getAttributes();
    $this->artisan('tenancy:fresh', ['--dry-run' => true])
        ->expectsOutputToContain('Would remove tenant')
        ->expectsOutputToContain('Would rebuild central once')
        ->assertSuccessful();
    expect($this->tenant->fresh()->getAttributes())->toBe($before)
        ->and(is_file($this->primary->path))->toBeTrue()
        ->and(is_file($this->operational->path))->toBeTrue();
});

it('cleans tenant files before rebuilding central and can omit visual data', function () {
    $this->artisan('tenancy:fresh', ['--force' => true, '--no-visual' => true])->assertSuccessful();
    expect(Tenant::query()->count())->toBe(0)
        ->and(TenantDatabase::query()->count())->toBe(0)
        ->and(is_file($this->primary->path))->toBeFalse()
        ->and(is_file($this->operational->path))->toBeFalse()
        ->and(DB::connection('central')->getSchemaBuilder()->hasTable('tenants'))->toBeTrue();
});

it('runs the visual fixture once after registered tenants have been removed', function () {
    $tracker = (object) ['calls' => 0, 'oldTenant' => $this->tenant->id];
    $this->app->bind(Database\Seeders\VisualTestSeeder::class, fn () => new class($tracker) extends Seeder
    {
        public function __construct(private object $tracker) {}

        public function run(): void
        {
            expect(Tenant::find($this->tracker->oldTenant))->toBeNull();
            $this->tracker->calls++;
        }
    });
    $this->artisan('tenancy:fresh', ['--force' => true])->assertSuccessful();
    expect($tracker->calls)->toBe(1);
});

it('retains central metadata when tenant resource cleanup fails', function () {
    TenantDatabase::create([
        'tenant_id' => $this->tenant->id, 'name' => 'Unowned schema', 'type' => 'operational',
        'driver' => 'mysql', 'database' => 'not_a_generated_schema', 'status' => 'active',
    ]);
    $this->artisan('tenancy:fresh', ['--force' => true])->assertFailed();
    expect(Tenant::find($this->tenant->id))->not->toBeNull()
        ->and(TenantDatabase::find($this->primary->id))->not->toBeNull();
});

it('refuses to reset while database migrations are pending', function () {
    OperationalDatabaseMigration::create([
        'tenant_id' => $this->tenant->id, 'tenant_database_id' => $this->operational->id,
        'status' => 'queued', 'phase' => 'queued', 'source_snapshot' => [],
    ]);
    $this->artisan('tenancy:fresh', ['--force' => true])->assertFailed();
    expect($this->tenant->fresh())->not->toBeNull()->and(is_file($this->operational->path))->toBeTrue();
});

it('rejects a SQLite path outside tenant storage before cleaning any tenant', function () {
    $this->operational->update(['path' => storage_path('unowned.sqlite')]);
    $this->artisan('tenancy:fresh', ['--force' => true])->assertFailed();
    expect($this->tenant->fresh()->status->value)->toBe('active')
        ->and(is_file($this->primary->path))->toBeTrue();
});

it('can initialize an empty central schema', function () {
    app(App\Actions\Tenants\DeleteTenant::class)->handle($this->tenant);
    DB::connection('central')->getSchemaBuilder()->dropAllTables();
    $this->artisan('tenancy:fresh', ['--force' => true, '--no-visual' => true])->assertSuccessful();
    expect(DB::connection('central')->getSchemaBuilder()->hasTable('tenants'))->toBeTrue();
});

it('refuses an incomplete registry before removing tenant resources', function () {
    DB::connection('central')->getSchemaBuilder()->drop('tenant_databases');
    $this->artisan('tenancy:fresh', ['--force' => true])->assertFailed();
    expect(Tenant::find($this->tenant->id))->not->toBeNull()->and(is_file($this->primary->path))->toBeTrue();
});
