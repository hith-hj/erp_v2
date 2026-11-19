<?php

declare(strict_types=1);

use App\Actions\Databases\QueueOperationalDatabaseMigration;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\OperationalDatabaseMigration;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->tenant = create_tenant_with_domain('migration-button.localhost', ['operational_database_driver' => 'mysql']);
    $this->database = create_operational_database($this->tenant);
    $this->base = 'http://'.central_host().'/tenants/'.$this->tenant->id;
    $this->url = $this->base.'/databases/'.$this->database->id.'/migrate';
});

it('shows the migration action and confirmation on both central database lists', function () {
    foreach ([$this->base, $this->base.'/databases'] as $url) {
        $this->actingAs($this->admin, 'central')->get($url)->assertOk()->assertSee('Migrate to MySQL')
            ->assertSee($this->url, false)->assertSee('data-confirm=', false);
    }
});

it('queues one central job without changing or pausing the source during the HTTP request', function () {
    $before = $this->database->getAttributes();
    $this->actingAs($this->admin, 'central')->from($this->base)->post($this->url)->assertRedirect($this->base);
    $migration = OperationalDatabaseMigration::sole();
    expect($migration->status)->toBe('queued')->and($migration->tenant_database_id)->toBe($this->database->id)
        ->and($this->database->fresh()->getAttributes())->toBe($before)
        ->and(DB::connection('central')->table('jobs')->where('queue', 'operational-migrations')->count())->toBe(1);
    $payload = json_decode(DB::connection('central')->table('jobs')->sole()->payload, true);
    expect($payload)->not->toHaveKey('tenant_ulid');
    $this->post($this->url)->assertConflict();
    $this->get($this->base)->assertOk()->assertSee('Queued')->assertDontSee('>Migrate to MySQL<', false);
    expect(OperationalDatabaseMigration::count())->toBe(1);
});

it('requires central authentication', function () {
    $this->post($this->url)->assertRedirect('http://'.central_host().'/login');
    $user = create_tenant_user();
    $this->actingAs($user, 'tenant')->post($this->url)->assertRedirect('http://'.central_host().'/login');
    expect(OperationalDatabaseMigration::count())->toBe(0);
});

it('rejects foreign and primary database identifiers', function () {
    $other = create_tenant_with_domain('other-migration.localhost');
    $foreign = create_operational_database($other);
    $primary = create_tenant_sqlite_database($this->tenant, DatabaseType::PRIMARY);
    foreach ([$foreign, $primary] as $database) {
        $this->actingAs($this->admin, 'central')->post($this->base.'/databases/'.$database->id.'/migrate')->assertNotFound();
    }
    expect(OperationalDatabaseMigration::count())->toBe(0);
});

it('checks the driver preference and source availability again on submission', function () {
    $this->tenant->update(['operational_database_driver' => 'sqlite']);
    $this->actingAs($this->admin, 'central')->post($this->url)->assertConflict();
    $this->get($this->base)->assertOk()->assertDontSee('>Migrate to MySQL<', false);
    $this->tenant->update(['operational_database_driver' => 'mysql']);
    $this->database->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->post($this->url)->assertConflict();
    expect(DB::connection('central')->table('jobs')->count())->toBe(0);
});

it('executes the queued worker and reports a provisioning failure without leaving SQLite paused', function () {
    config()->set('tenancy.provisioning_connection', 'central');
    $migration = app(QueueOperationalDatabaseMigration::class)->handle($this->admin, $this->tenant, $this->database->id);
    $this->artisan('queue:work', ['connection' => 'operational-migrations', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    expect($migration->fresh()->status)->toBe('failed')
        ->and($this->database->fresh()->status)->toBe(DatabaseStatus::ACTIVE)
        ->and(DB::connection('central')->table('jobs')->count())->toBe(0);
    $this->actingAs($this->admin, 'central')->get($this->base)->assertOk()->assertSee('Failed')->assertSee('Migrate to MySQL');
});
