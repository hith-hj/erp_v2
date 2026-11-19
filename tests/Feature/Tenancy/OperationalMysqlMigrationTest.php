<?php

declare(strict_types=1);

use App\Actions\Databases\MigrateOperationalDatabaseToMysql;
use App\Actions\Tenants\DeleteTenant;
use App\Enums\DatabaseStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Services\Database\DatabaseLimitGuard;
use App\Services\Database\OperationalDatabaseTransfer;
use Illuminate\Support\Facades\DB;

it('restores the SQLite workspace after provisioning fails', function () {
    $tenant = create_tenant_with_domain('migration.localhost', ['operational_database_driver' => 'mysql']);
    $source = create_operational_database($tenant);
    config()->set('tenancy.provisioning_connection', 'central');
    expect(fn () => app(MigrateOperationalDatabaseToMysql::class)->handle($tenant, $source->id))
        ->toThrow(RuntimeException::class, 'SQLite was restored');
    expect($source->fresh()->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($source->fresh()->is_default)->toBeTrue()
        ->and(OperationalDatabaseMigration::first()->status)->toBe('failed');
    DB::connection('operational')->table('units')->insert(['id' => (string) Illuminate\Support\Str::ulid(), 'code' => 'EA', 'name' => 'Each']);
    expect(DB::connection('operational')->table('units')->count())->toBe(1);
});

it('recovers an interrupted migration and keeps its plan slot while paused', function () {
    $tenant = create_tenant_with_domain('recovery.localhost', ['operational_database_driver' => 'mysql']);
    $source = create_operational_database($tenant);
    $migration = OperationalDatabaseMigration::create([
        'tenant_id' => $tenant->id, 'tenant_database_id' => $source->id,
        'status' => 'running', 'phase' => 'source_locked',
        'source_snapshot' => ['status' => 'active', 'is_default' => true],
    ]);
    app(OperationalDatabaseTransfer::class)->guard(DB::connection('operational'), $migration->id, true);
    $source->update(['status' => DatabaseStatus::MIGRATING]);
    expect(app(DatabaseLimitGuard::class)->activeOperationalCount($tenant))->toBe(1);
    expect(fn () => app(DeleteTenant::class)->handle($tenant))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->artisan('tenant:database:migrate-mysql', ['--tenant' => $tenant->id, '--database' => $source->id, '--rollback' => true])->assertSuccessful();
    expect($source->fresh()->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($migration->fresh()->phase)->toBe('rolled_back');
    DB::connection('operational')->table('units')->insert(['id' => (string) Illuminate\Support\Str::ulid(), 'code' => 'EA', 'name' => 'Each']);
});

it('requires explicit execution and refuses migration without the MySQL preference', function () {
    $tenant = create_tenant_with_domain('explicit.localhost');
    $source = create_operational_database($tenant);
    $this->artisan('tenant:database:migrate-mysql', ['--tenant' => $tenant->id, '--database' => $source->id])->assertExitCode(2);
    expect(fn () => app(MigrateOperationalDatabaseToMysql::class)->handle($tenant, $source->id))
        ->toThrow(RuntimeException::class, 'tenant MySQL preference');
    expect($source->fresh()->status)->toBe(DatabaseStatus::ACTIVE)->and(OperationalDatabaseMigration::count())->toBe(0);
});
