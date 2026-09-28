<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 12 — Queue tenant attachment (Steps 12.3, 12.4 / Spec §36, §29)
|--------------------------------------------------------------------------
*/

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareQueue;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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
        ->and(config('database.connections.operational.database'))->toBe($germany->path);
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

    app(TenantAwareQueue::class)->restoreFromPayload([
        TenantAwareQueue::TENANT_PAYLOAD_KEY => $acme->id,
        TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $globexGermany->id,
    ]);

    // The tenant is restored; the foreign operational database is silently refused.
    expect(tenant()?->id)->toBe($acme->id)
        ->and(operationalDatabase())->toBeNull();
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
