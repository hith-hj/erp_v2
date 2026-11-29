<?php

declare(strict_types=1);

use App\Enums\TenantStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Monitoring\RequestMetrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

it('restricts monitoring to the central host and signed-in central users', function () {
    $this->get('http://'.central_host().'/system-monitoring')->assertRedirect('/login');
    $this->actingAs(create_central_user(), 'central')
        ->get('http://tenant.localhost/system-monitoring')->assertNotFound();
});

it('shows completed-minute request aggregates and records rendered server errors', function () {
    $this->travelTo(now()->startOfMinute());
    config([
        'cache.default' => 'database',
        'cache.stores.database.connection' => 'central',
        'queue.failed.database' => 'central',
        'monitoring.request_metrics' => true,
        'monitoring.request_metrics_path' => $this->tenantStorageRoot().'/request-metrics',
    ]);

    Route::get('/request-metrics-fixture', fn () => abort(503))->name('tenant.documents.metrics-fixture');
    $this->get('/request-metrics-fixture')->assertServiceUnavailable();

    $tenant = create_tenant_with_domain('metrics.localhost');
    $sessionId = Str::random(40);
    config(['session.driver' => 'database', 'session.connections.tenant' => 'central']);
    DB::connection('central')->table(config('session.tables.tenant'))->insert([
        'id' => $sessionId,
        'tenant_id' => $tenant->id,
        'payload' => base64_encode(serialize(['fixture' => true])),
        'last_activity' => now()->timestamp,
    ]);
    Route::get('/session-metrics-fixture', fn () => response('session fixture'))
        ->middleware('web')->name('tenant.ledgers.metrics-fixture');
    $this->withCookie(config('session.cookie'), $sessionId)->get('http://metrics.localhost/session-metrics-fixture')->assertOk();
    config(['session.driver' => 'array']);

    $this->travel(1)->minutes();

    $metrics = app(RequestMetrics::class);
    $now = now()->timestamp;
    for ($request = 0; $request < 19; $request++) {
        $metrics->record('tenant.inventories.show', false, 180, $now - 60);
    }
    $metrics->record('tenant.stock.store', true, 1000, $now - 120, 173);
    $metrics->record('tenant.stock.store', true, 1000, $now);
    $metrics->record('tenant.stock.store', true, 1000, $now - 3660);
    $metrics->record('central.monitoring.index', true, 1000, $now - 60);

    $this->artisan('monitoring:collect')->assertSuccessful();
    $url = 'http://'.central_host().'/system-monitoring';
    $this->actingAs(create_central_user(), 'central')->get($url)->assertOk()
        ->assertViewHas('requestMetrics', fn (array $summary) => $summary['inventory']['requests'] === 20
            && $summary['inventory']['p95_ms'] === 200
            && (float) $summary['inventory']['error_rate'] === 5.0
            && $summary['documents']['requests'] === 1
            && (float) $summary['documents']['error_rate'] === 100.0
            && $summary['inventory']['session_updates'] === 1
            && $summary['inventory']['session_p95_ms'] === 200
            && $summary['documents']['session_p95_ms'] === null
            && $summary['ledgers']['session_updates'] === 1)
        ->assertSee('Request performance')
        ->assertSee('p95 session update')
        ->assertSee('5.00%')
        ->assertSee('200 ms');
});

it('displays the last background snapshot and marks stale data as unknown', function () {
    $this->freezeTime();
    config([
        'cache.default' => 'database',
        'cache.stores.database.connection' => 'central',
        'queue.failed.database' => 'central',
    ]);
    $this->actingAs(create_central_user(), 'central');
    $url = 'http://'.central_host().'/system-monitoring';
    $this->get($url)->assertOk()->assertSee('Waiting for the first monitoring snapshot.');

    $central = DB::connection('central');
    $time = now()->timestamp;
    $central->table('jobs')->insert([
        ['queue' => 'inbox-delivery', 'payload' => '{}', 'attempts' => 0, 'created_at' => $time - 360, 'available_at' => $time - 360, 'reserved_at' => null],
        ['queue' => 'inbox-delivery', 'payload' => '{}', 'attempts' => 0, 'created_at' => $time - 720, 'available_at' => $time + 60, 'reserved_at' => null],
    ]);
    $central->table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'operational-migrations', 'queue' => 'operational-migrations',
        'payload' => '{}', 'exception' => 'Private queue exception', 'failed_at' => now(),
    ]);

    Tenant::factory()->create(['name' => 'Stalled workspace', 'status' => TenantStatus::PROVISIONING, 'created_at' => now()->subMinutes(20)]);
    Tenant::factory()->create(['name' => 'New workspace', 'status' => TenantStatus::PROVISIONING]);
    $database = TenantDatabase::factory()->create(['name' => 'Needs recovery']);
    $recovered = TenantDatabase::factory()->create(['name' => 'Recovered database']);

    foreach ([[$database, 'recovery_required', 1], [$recovered, 'failed', 2], [$recovered, 'completed', 1]] as [$affected, $status, $minutesAgo]) {
        OperationalDatabaseMigration::query()->create([
            'id' => (string) Str::ulid(now()->subMinutes($minutesAgo)),
            'tenant_id' => $affected->tenant_id, 'tenant_database_id' => $affected->id,
            'status' => $status, 'phase' => 'test', 'source_snapshot' => [], 'error' => 'Private migration detail',
        ]);
    }

    $this->artisan('monitoring:collect')->assertSuccessful();
    $central->table('jobs')->where('queue', 'inbox-delivery')->delete();

    $this->get($url)->assertOk()
        ->assertViewHas('queues', fn (array $queues) => ($queues['inbox-delivery']['pending'] ?? null) === 1 && ($queues['operational-migrations']['failures'] ?? null) === 1)
        ->assertSee('6 min 0 sec')
        ->assertSeeInOrder(['Database migration requires recovery', 'Tenant provisioning stalled'])
        ->assertSee(route('central.tenants.databases.index', ['tenant' => $database->tenant_id, 'search' => $database->name]))
        ->assertDontSee('New workspace')
        ->assertDontSee('Recovered database')
        ->assertDontSee('Private queue exception')
        ->assertDontSee('Private migration detail');

    $this->travel(3)->minutes();
    $this->get($url)->assertOk()
        ->assertViewHas('schedulerStatus', 'degraded')
        ->assertViewHas('databaseStatus', 'unknown')
        ->assertSee('Tenant issue data is unavailable.')
        ->assertDontSee('6 min 0 sec');
});
