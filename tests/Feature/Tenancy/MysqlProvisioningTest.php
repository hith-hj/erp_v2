<?php

declare(strict_types=1);

use App\Actions\Databases\ProvisionTenantDatabase;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Services\Database\MysqlDatabaseProvisioner;
use App\Services\Database\TenantConnectionFactory;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (getenv('ERP_TEST_MYSQL') !== '1') {
        $this->markTestSkipped('Set ERP_TEST_MYSQL=1 to use the configured MySQL server with disposable schemas.');
    }
    $this->tenant = create_tenant_with_domain('mysql-test.localhost', ['operational_database_driver' => 'mysql']);
});

afterEach(function () {
    if (! isset($this->tenant)) {
        return;
    }
    foreach ($this->tenant->databases()->where('driver', 'mysql')->get() as $database) {
        app(TenantConnectionManager::class)->forget($database->type);
        app(MysqlDatabaseProvisioner::class)->discard($database);
    }
});

it('provisions primary and operational MySQL schemas with isolated encrypted accounts', function () {
    $primary = app(ProvisionTenantDatabase::class)->handle($this->tenant, DatabaseType::PRIMARY, DatabaseDriver::MYSQL);
    $operational = app(ProvisionTenantDatabase::class)->handle($this->tenant, DatabaseType::OPERATIONAL);
    expect($primary->driver)->toBe(DatabaseDriver::MYSQL)
        ->and($operational->driver)->toBe(DatabaseDriver::MYSQL)
        ->and($primary->username)->not->toBe($operational->username)
        ->and($operational->getRawPassword())->not->toBe($operational->password);
    expect(DB::connection('primary')->table('roles')->where('name', 'admin')->exists())->toBeTrue();
    expect(fn () => DB::connection('operational')->select('SELECT * FROM `'.$primary->database.'`.users'))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('removes a newly created schema and account when initialization fails', function () {
    $failed = null;
    expect(function () use (&$failed) {
        return app(ProvisionTenantDatabase::class)->handle(
            $this->tenant, DatabaseType::OPERATIONAL, seed: false,
            initialize: function ($database) use (&$failed): void {
                $failed = $database;
                throw new RuntimeException('Deliberate initialization failure.');
            },
        );
    })->toThrow(RuntimeException::class, 'Deliberate initialization failure.');
    expect($failed)->not->toBeNull();
    $config = DB::connection(config('tenancy.provisioning_connection'))->getConfig();
    unset($config['url'], $config['name']);
    $config['database'] = '';
    $server = DB::build($config);
    try {
        expect($server->table('information_schema.schemata')->where('schema_name', $failed->database)->exists())->toBeFalse();
        expect($server->table('mysql.user')->where('User', $failed->username)->exists())->toBeFalse();
    } finally {
        $server->disconnect();
    }
});

it('migrates a disposable SQLite workspace without changing its identity or grants', function () {
    $primary = create_tenant_primary_database($this->tenant);
    $source = create_operational_database($this->tenant);
    $user = create_tenant_user();
    $grant = App\Models\Primary\UserDatabaseAccess::create(['user_id' => $user->id, 'tenant_database_id' => $source->id]);
    $oldPath = $source->path;
    $currencyId = (string) Illuminate\Support\Str::ulid();
    $cashierId = (string) Illuminate\Support\Str::ulid();
    DB::connection('operational')->table('currencies')->insert([
        'id' => $currencyId, 'name' => 'Test dollar', 'code' => 'USD', 'rate_to_default' => '1.00000000', 'default_slot' => 1,
    ]);
    DB::connection('operational')->table('cashiers')->insert([
        'id' => $cashierId, 'name' => 'Archived cash', 'currency_id' => $currencyId,
        'balance' => '12345678901234567890.12345678', 'deleted_at' => '2026-11-18 12:34:56', 'version' => 7,
    ]);
    $result = app(App\Actions\Databases\QueueOperationalDatabaseMigration::class)->handle(create_central_user(), $this->tenant, $source->id);
    $this->artisan('queue:work', ['connection' => 'operational-migrations', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    app(TenantConnectionManager::class)->configure($primary);
    $result->refresh();
    $this->assertSame('completed', $result->status, $result->error ?? $result->phase);
    expect($result->status)->toBe('completed')
        ->and($result->verification['cashiers']['rows'])->toBe(1)
        ->and($source->fresh()->driver)->toBe(DatabaseDriver::MYSQL)
        ->and($source->fresh()->is_default)->toBeTrue()
        ->and($grant->fresh()->tenant_database_id)->toBe($source->id)
        ->and($this->tenant->databases()->count())->toBe(2)
        ->and(is_file($oldPath))->toBeTrue();
    $connection = DB::build(app(TenantConnectionFactory::class)->make($source->fresh()));
    $old = DB::build(['driver' => 'sqlite', 'database' => $oldPath, 'prefix' => '']);
    try {
        $row = $connection->table('cashiers')->find($cashierId);
        expect($row->balance)->toBe('12345678901234567890.12345678')->and($row->deleted_at)->toBe('2026-11-18 12:34:56');
        expect(fn () => $old->table('currencies')->where('id', $currencyId)->update(['name' => 'Stale writer']))
            ->toThrow(Illuminate\Database\QueryException::class, 'Database is paused for migration');
        // Deliberately corrupt only the retained disposable source to exercise
        // destination FK verification and transactional rollback without new DDL.
        $transfer = app(App\Services\Database\OperationalDatabaseTransfer::class);
        $transfer->guard($old, $result->id, false);
        $old->statement('PRAGMA foreign_keys=OFF');
        $old->table('cashiers')->where('id', $cashierId)->update(['currency_id' => (string) Illuminate\Support\Str::ulid()]);
        expect(fn () => $transfer->copy($old, $connection))->toThrow(RuntimeException::class, 'Foreign key verification failed');
        expect($connection->table('cashiers')->find($cashierId)->currency_id)->toBe($currencyId);
    } finally {
        $connection->disconnect();
        $old->disconnect();
    }
});
