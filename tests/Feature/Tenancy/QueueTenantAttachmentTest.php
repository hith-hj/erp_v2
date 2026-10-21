<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 12 — Queue tenant attachment (Steps 12.3, 12.4 / Spec §36, §29)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Enums\TenantStatus;
use App\Exceptions\TenantException;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareQueue;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fixtures\Tenancy\DatabaseScopeProbeJob;
use Tests\Fixtures\Tenancy\ProbeJob;

beforeEach(function () {
    // The harness only migrates the central/primary schema; the framework's own
    // `jobs` table is needed to inspect a *stored* payload for real.
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => ['database/migrations'],
        '--force' => true,
    ]);

    config()->set('queue.connections.central_database', [
        'driver' => 'database',
        'connection' => 'central',
        'table' => 'jobs',
        'queue' => 'default',
        'retry_after' => 90,
        'after_commit' => false,
    ]);

    $this->queue = 'central_database';
});

it('attaches the tenant and operational database identity to a dispatched payload', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $germany = create_operational_database($acme, ['name' => 'germany']);

    app(TenantContext::class)->setTenant($acme);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);

    Queue::connection($this->queue)->push(new ProbeJob);

    $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);

    expect($payload)->toMatchArray([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $germany->id,
    ]);
});

it('attaches only the tenant when no operational database is selected', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    app(TenantContext::class)->setTenant($acme);

    Queue::connection($this->queue)->push(new ProbeJob);

    $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);

    expect($payload)->toMatchArray([TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id])
        ->and($payload)->not->toHaveKey(TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY);
});

it('leaves central jobs without a tenant identity', function () {
    Queue::connection($this->queue)->push(new ProbeJob);

    $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);

    expect($payload)->not->toHaveKey(TenantAwareQueue::TENANT_PAYLOAD_KEY)
        ->and($payload)->not->toHaveKey(TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY);
});

it('rebuilds the tenancy context from a job payload', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);
    $germany = create_operational_database($acme, ['name' => 'germany']);

    // Simulate a fresh worker: nothing resolved yet.
    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    $restored = app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $germany->id,
    ]);

    expect($restored)->toBeTrue()
        ->and(tenant()?->id)->toBe($acme->id)
        ->and(config('database.connections.primary.database'))->toBe($primary->path)
        ->and(operationalDatabase()?->id)->toBe($germany->id)
        ->and(config('database.connections.operational.database'))->toBe($germany->path)
        ->and(config('cache.stores.'.config('cache.default').'.prefix'))->toBe('tenant:'.$acme->id.':ds:'.$germany->id.':')
        ->and(config('filesystems.disks.local.root'))->toBe(tenants_storage_path($acme->id, 'databases', $germany->id, 'private'));
});

it('ignores a payload without a tenant identity', function () {
    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    expect(app(TenantAwareQueue::class)->restoreFromPayload([]))->toBeFalse()
        ->and(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull();
});

it('refuses a payload operational database that belongs to another tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $globex = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($globex);
    $globexGermany = create_operational_database($globex, ['name' => 'germany']);

    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    expect(fn () => app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $globexGermany->id,
    ]))->toThrow(TenantException::class);

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull();
});

it('never leaks one tenant into the next job on a shared worker', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $acmePrimary = create_tenant_primary_database($acme);

    $globex = create_tenant_with_domain('globex.localhost');
    $globexPrimary = create_tenant_primary_database($globex);

    $queue = app(TenantAwareQueue::class);

    $queue->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id]);

    expect(tenant()?->id)->toBe($acme->id)
        ->and(config('database.connections.primary.database'))->toBe($acmePrimary->path);

    // `Queue::after` clears both contexts between jobs.
    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    $queue->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $globex->id]);

    expect(tenant()?->id)->toBe($globex->id)
        ->and(config('database.connections.primary.database'))->toBe($globexPrimary->path);
});

it('restores and tears down the context around a real worker job', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id]);

    // The listeners were installed once in TenancyServiceProvider::boot().
    event(new JobProcessing('sync', $job));

    expect(tenant()?->id)->toBe($acme->id)
        ->and(config('database.connections.primary.database'))->toBe($primary->path);

    event(new JobProcessed('sync', $job));

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull();
});

it('registers the tenant-aware queue as a process singleton', function () {
    expect(app(TenantAwareQueue::class))->toBe(app(TenantAwareQueue::class));
});

it('unbinds both databases when a worker job finishes or fails', function (string $outcome) {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $database = create_operational_database($acme);
    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id,
    ]);

    event(new JobProcessing($this->queue, $job));
    expect(DB::connection('operational')->selectOne('SELECT 1 AS ready')->ready)->toBe(1);

    event(match ($outcome) {
        'processed' => new JobProcessed($this->queue, $job),
        'exception' => new JobExceptionOccurred($this->queue, $job, new RuntimeException('Job failed')),
        'failed' => new JobFailed($this->queue, $job, new RuntimeException('Job failed')),
    });

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull()
        ->and(config('cache.stores.'.config('cache.default').'.prefix'))->toBe('central:')
        ->and(config('filesystems.disks.local.root'))->toBe(config('filesystems.canonical_roots.local'))
        ->and(DB::getConnections())->not->toHaveKeys(['primary', 'operational']);
    expect(fn () => DB::connection('primary'))->toThrow(InvalidArgumentException::class);
    expect(fn () => DB::connection('operational'))->toThrow(InvalidArgumentException::class);
    expect(DB::connection('central')->table('tenants')->where('id', $acme->id)->exists())->toBeTrue();
})->with(['processed', 'exception', 'failed']);

it('starts central and primary-only jobs without a previous operational binding', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $database = create_operational_database($acme);
    $globex = create_tenant_with_domain('globex.localhost');
    $primary = create_tenant_primary_database($globex);
    $queue = app(TenantAwareQueue::class);

    $queue->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id,
    ]);

    // No cleanup event: restoration itself must remove any stale bindings.
    expect($queue->restoreFromPayload([]))->toBeFalse();
    expect(fn () => DB::connection('primary'))->toThrow(InvalidArgumentException::class);
    expect(fn () => DB::connection('operational'))->toThrow(InvalidArgumentException::class);

    $queue->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $globex->id]);
    expect(DB::connection('primary')->getDatabaseName())->toBe($primary->path)
        ->and(operationalDatabase())->toBeNull();
    expect(fn () => DB::connection('operational'))->toThrow(InvalidArgumentException::class);
});

it('rejects malformed or missing queued tenants instead of running as central', function (array $payload) {
    expect(fn () => app(TenantAwareQueue::class)->restoreFromPayload($payload))
        ->toThrow(TenantException::class);

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull();
})->with([
    'null tenant' => [[TenantAwareQueue::TENANT_PAYLOAD_KEY => null]],
    'empty tenant' => [[TenantAwareQueue::TENANT_PAYLOAD_KEY => '']],
    'array tenant' => [[TenantAwareQueue::TENANT_PAYLOAD_KEY => ['invalid']]],
    'invalid tenant identifier' => [[TenantAwareQueue::TENANT_PAYLOAD_KEY => 'invalid']],
    'missing tenant' => [[TenantAwareQueue::TENANT_PAYLOAD_KEY => (string) Str::ulid()]],
    'operational database without tenant' => [[TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => (string) Str::ulid()]],
]);

it('rejects queued work for inactive tenants', function (TenantStatus $status) {
    $tenant = create_tenant_with_domain('inactive.localhost', ['status' => $status]);

    expect(fn () => app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $tenant->id,
    ]))->toThrow(TenantException::class);

    expect(tenant())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull();
})->with([
    TenantStatus::PROVISIONING, TenantStatus::SUSPENDED, TenantStatus::FAILED,
    TenantStatus::DELETING, TenantStatus::DELETED,
]);

it('clears a partially restored job when its operational database is unavailable', function (string $reason) {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $database = create_operational_database($acme);

    $identifier = match ($reason) {
        'missing' => (string) Str::ulid(),
        'malformed' => 'invalid',
        'null' => null,
        default => $database->id,
    };

    if ($reason === 'suspended') {
        $database->update(['status' => DatabaseStatus::SUSPENDED]);
    } elseif ($reason === 'missing file') {
        $database->update(['path' => $this->tenantStorageRoot().'/nonexistent.sqlite']);
    }

    expect(fn () => app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $identifier,
    ]))->toThrow($reason === 'missing file' ? SQLiteDatabaseDoesNotExistException::class : TenantException::class);

    expect(tenant())->toBeNull()
        ->and(operationalDatabase())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull();
})->with(['missing', 'malformed', 'null', 'suspended', 'missing file']);

it('rejects a tenant job without an active primary database and clears old bindings', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    app(TenantAwareQueue::class)->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id]);
    $bare = create_tenant_with_domain('bare.localhost');

    expect(fn () => app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $bare->id,
    ]))->toThrow(TenantException::class);

    expect(tenant())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull();
});

it('keeps the caller context and open transaction intact for synchronous jobs', function (bool $fails) {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);
    $database = create_operational_database($acme);
    app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id,
    ]);
    $connection = DB::connection('operational');
    $connection->beginTransaction();
    $marker = (string) Str::ulid();
    $connection->table('materials')->insert(['id' => $marker, 'name' => 'Uncommitted']);

    try {
        if ($fails) {
            expect(fn () => Queue::connection('sync')->push(new DatabaseScopeProbeJob('sync', true)))
                ->toThrow(RuntimeException::class, 'Probe job failed');
        } else {
            Queue::connection('sync')->push(new ProbeJob);
        }

        expect(tenant()?->id)->toBe($acme->id)
            ->and(operationalDatabase()?->id)->toBe($database->id)
            ->and(DB::connection('primary')->getDatabaseName())->toBe($primary->path)
            ->and(DB::connection('operational'))->toBe($connection)
            ->and($connection->transactionLevel())->toBe(1)
            ->and($connection->table('materials')->where('id', $marker)->exists())->toBeTrue();
    } finally {
        $connection->rollBack();
    }

    expect($connection->table('materials')->where('id', $marker)->exists())->toBeFalse();
})->with(['successful job' => [false], 'failed job' => [true]]);

it('processes successive tenant, primary-only and central jobs with isolated database bindings', function () {
    DatabaseScopeProbeJob::$observations = [];
    $acme = create_tenant_with_domain('acme.localhost');
    $acmePrimary = create_tenant_primary_database($acme);
    $database = create_operational_database($acme);
    $globex = create_tenant_with_domain('globex.localhost');
    $globexPrimary = create_tenant_primary_database($globex);
    $queue = app(TenantAwareQueue::class);

    $queue->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id,
    ]);
    Queue::connection($this->queue)->push(new DatabaseScopeProbeJob('acme'));
    $queue->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $globex->id]);
    Queue::connection($this->queue)->push(new DatabaseScopeProbeJob('globex'));
    $queue->restoreFromPayload([]);
    Queue::connection($this->queue)->push(new DatabaseScopeProbeJob('central'));

    $worker = app('queue.worker');
    foreach (['acme', 'globex', 'central'] as $label) {
        $job = Queue::connection($this->queue)->pop();
        expect($job)->not->toBeNull();
        $worker->process($this->queue, $job, new WorkerOptions(maxTries: 1));

        expect(config('database.connections.primary'))->toBeNull()
            ->and(config('database.connections.operational'))->toBeNull();
    }

    expect(DatabaseScopeProbeJob::$observations)->toBe([
        ['label' => 'acme', 'tenant' => $acme->id, 'primary' => $acmePrimary->path, 'operational' => $database->path],
        ['label' => 'globex', 'tenant' => $globex->id, 'primary' => $globexPrimary->path, 'operational' => null],
        ['label' => 'central', 'tenant' => null, 'primary' => null, 'operational' => null],
    ]);
});

it('rejects unavailable job contexts before executing the body and recovers for the next job', function () {
    DatabaseScopeProbeJob::$observations = [];
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $database = create_operational_database($acme);
    app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id,
    ]);
    Queue::connection($this->queue)->push(new DatabaseScopeProbeJob('must not run'));
    $acme->update(['status' => TenantStatus::SUSPENDED]);

    $worker = app('queue.worker');
    $job = Queue::connection($this->queue)->pop();

    expect(fn () => $worker->process($this->queue, $job, new WorkerOptions(maxTries: 1)))
        ->toThrow(TenantException::class);

    expect(DatabaseScopeProbeJob::$observations)->toBe([])
        ->and(tenant())->toBeNull()
        ->and(config('database.connections.primary'))->toBeNull()
        ->and(config('database.connections.operational'))->toBeNull();

    Queue::connection($this->queue)->push(new DatabaseScopeProbeJob('central'));
    $worker->process($this->queue, Queue::connection($this->queue)->pop(), new WorkerOptions(maxTries: 1));

    expect(DatabaseScopeProbeJob::$observations)->toBe([
        ['label' => 'central', 'tenant' => null, 'primary' => null, 'operational' => null],
    ]);
});
