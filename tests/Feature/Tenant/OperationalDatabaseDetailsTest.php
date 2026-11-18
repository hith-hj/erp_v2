<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Models\Primary\Role;
use App\Services\Database\DatabaseLimitGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->database = create_operational_database($this->tenant, ['name' => 'Main']);
    $this->admin = create_tenant_user();
    $this->admin->roles()->attach(Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($this->admin, $this->database);
    $this->actingAs($this->admin, 'tenant');
    $this->uri = 'http://acme.localhost/databases/'.$this->database->id;
});

it('shows live counts and size without changing the selected connection', function () {
    $path = config('database.connections.operational.database');
    $response = $this->get($this->uri)->assertOk()->assertSee('Main')->assertSee('Deactivate')
        ->assertSee('Archive database')->assertSee('Download SQLite database')->assertDontSee('Table row counts');
    expect($response->viewData('tables'))->toHaveKey('materials', 0);
    expect($this->database->fresh()->size_bytes)->toBeGreaterThan(0);
    expect(config('database.connections.operational.database'))->toBe($path);
    $this->get('http://acme.localhost/databases')->assertOk()->assertSee($this->uri, false);
    $this->withSession(['locale' => 'ar'])->get($this->uri)->assertOk()
        ->assertSee('ملخص قاعدة البيانات')->assertDontSee('database-details.');
});

it('deactivates the tenant default across sessions and can activate it again', function () {
    $this->post($this->uri.'/deactivate')->assertRedirect($this->uri);
    expect($this->database->fresh()->is_default)->toBeFalse();
    $this->get('http://acme.localhost/materials')->assertStatus(409);
    $this->post('http://acme.localhost/databases/select', ['database' => $this->database->id])->assertRedirect();
    expect($this->database->fresh()->is_default)->toBeTrue();
});

it('archives without deleting records or freeing its plan slot and restores without selecting', function () {
    $this->post($this->uri.'/deactivate')->assertRedirect($this->uri);
    $this->post($this->uri.'/archive')->assertRedirect($this->uri);
    expect($this->database->fresh()->status)->toBe(DatabaseStatus::ARCHIVED)
        ->and($this->database->fresh()->is_default)->toBeFalse();
    expect(app(DatabaseLimitGuard::class)->activeOperationalCount($this->tenant))->toBe(1);
    $this->get($this->uri)->assertOk()->assertSee('Restore database')->assertDontSee('name="database"', false);
    $this->get('http://acme.localhost/databases')->assertOk()->assertSee('Archived');
    $this->post('http://acme.localhost/databases/select', ['database' => $this->database->id])->assertNotFound();
    $this->post($this->uri.'/restore')->assertRedirect($this->uri);
    expect($this->database->fresh()->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($this->database->fresh()->is_default)->toBeFalse();
    expect(DB::connection('primary')->table('activity_log')->where('action_type', 'database_archive')->count())->toBe(1);
});

it('rejects archiving the active default without modifying its state or recording an archive', function () {
    $this->get($this->uri)->assertOk()->assertSee('Deactivate this database or activate another database before archiving it.');
    $this->from($this->uri)->post($this->uri.'/archive')->assertRedirect($this->uri)->assertSessionHasErrors('database');
    expect($this->database->fresh()->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($this->database->fresh()->is_default)->toBeTrue();
    expect(DB::connection('primary')->table('activity_log')->where('action_type', 'database_archive')->count())->toBe(0);
});

it('requires an explicit grant even for administrators', function () {
    $this->admin->databases()->delete();
    $this->get($this->uri)->assertForbidden();
    $this->get($this->uri.'/download')->assertForbidden();
    $this->post($this->uri.'/archive')->assertForbidden();
});

it('limits whole database inspection and management for delegated database users', function () {
    $user = create_tenant_user('delegate@acme.test');
    $permission = App\Models\Primary\Permission::firstOrCreate(['name' => 'databases.*']);
    $user->permissions()->attach($permission);
    grant_operational_database_access($user, $this->database);
    $this->actingAs($user, 'tenant')->get($this->uri)->assertOk()
        ->assertViewHas('tables', null)->assertDontSee('Download SQLite database')->assertDontSee('Archive database');
    foreach (['archive', 'restore'] as $operation) {
        $this->post($this->uri.'/'.$operation)->assertForbidden();
    }
    $this->get($this->uri.'/download')->assertForbidden();
    $this->database->update(['status' => DatabaseStatus::ARCHIVED, 'is_default' => false]);
    $this->get($this->uri)->assertForbidden();
    $this->get('http://acme.localhost/databases')->assertOk()->assertDontSee('Main');
    expect(Gate::forUser($user)->allows('databases.archive'))->toBeFalse();
});

it('rejects primary and foreign database ids on all endpoints', function () {
    $other = create_tenant_with_domain('other.localhost');
    $foreign = create_operational_database($other);
    foreach ([$foreign, $this->tenant->primaryDatabase()] as $database) {
        $uri = 'http://acme.localhost/databases/'.$database->id;
        $this->get($uri)->assertNotFound();
        $this->get($uri.'/download')->assertNotFound();
        $this->post($uri.'/archive')->assertNotFound();
    }
});

it('downloads a standalone SQLite database including committed WAL writes and archived records', function () {
    DB::connection('operational')->statement('PRAGMA journal_mode = WAL');
    DB::connection('operational')->statement('PRAGMA wal_autocheckpoint = 0');
    DB::connection('operational')->table('units')->insert([
        'id' => (string) Illuminate\Support\Str::ulid(), 'name' => 'Archived unit', 'code' => 'OLD',
        'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $units = [];
    for ($index = 0; $index < 505; $index++) {
        $units[] = ['id' => (string) Illuminate\Support\Str::ulid(), 'name' => 'Unit '.$index, 'code' => 'U'.$index];
    }
    DB::connection('operational')->table('units')->insert($units);
    clearstatcache();
    expect(filesize($this->database->path.'-wal'))->toBeGreaterThan(0);
    $response = $this->get($this->uri.'/download')->assertOk()->assertDownload('database-'.$this->database->id.'.sqlite');
    $path = $response->baseResponse->getFile()->getPathname();
    try {
        expect(file_get_contents($path, false, null, 0, 16))->toBe("SQLite format 3\0");
        $copy = new PDO('sqlite:'.$path);
        expect($copy->query('PRAGMA integrity_check')->fetchColumn())->toBe('ok');
        expect((int) $copy->query('SELECT COUNT(*) FROM units')->fetchColumn())->toBe(506);
        expect($copy->query("SELECT deleted_at FROM units WHERE code = 'OLD'")->fetchColumn())->not->toBeNull();
        $tables = $copy->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        expect($tables)->toContain('materials', 'units', 'migrations')->not->toContain('users', 'tenant_databases', 'activity_log');
        expect($copy->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index'")->fetchColumn())->toBeGreaterThan(0);
        $copy = null;
        expect(DB::connection('operational')->table('units')->count())->toBe(506);
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    } finally {
        unlink($path);
    }
});
