<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\UserDatabaseAccess;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->database = create_operational_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->admin = create_tenant_user();
    $this->admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $this->reader = create_tenant_user('reader@acme.test');
    $this->actingAs($this->admin, 'tenant');
});

it('shows admins the management screen without requiring a database grant', function () {
    $this->get('http://acme.localhost/databases/manage')->assertOk()
        ->assertSee($this->database->name)->assertSee($this->reader->email);
    $this->get('http://acme.localhost/databases')->assertOk()->assertSee('Database access control');
});

it('excludes database deletion from permission forms and exposes no tenant deletion endpoint', function () {
    $this->get('http://acme.localhost/roles/create')->assertOk()->assertDontSee('databases.delete');
    $this->get('http://acme.localhost/users/create')->assertOk()->assertDontSee('databases.delete');
    $this->delete('http://acme.localhost/databases/'.$this->database->id)->assertStatus(405);
    expect($this->database->fresh())->not->toBeNull();
});

it('separates provisioning forms from existing database access controls', function () {
    $this->get('http://acme.localhost/databases/create')->assertOk()
        ->assertDontSee('name="driver"', false)
        ->assertSee('name="copy_mode"', false)->assertDontSee('name="user_search"', false)
        ->assertDontSee('Save access');
    $this->get('http://acme.localhost/databases/manage')->assertOk()
        ->assertSee('name="user_search"', false)->assertSee('Save access')
        ->assertDontSee('name="copy_mode"', false)->assertDontSee('name="driver"', false);
    $this->actingAs($this->reader, 'tenant')->get('http://acme.localhost/databases/create')->assertForbidden();
});

it('denies managers with unrelated and policy-named permissions', function () {
    $manager = create_tenant_user('manager@acme.test');
    $role = Role::firstOrCreate(['name' => 'manager']);
    foreach (['unrelated.operation', 'manage', 'updateAccess', 'select'] as $name) {
        $role->permissions()->attach(Permission::firstOrCreate(['name' => $name]));
    }
    $manager->roles()->attach($role);
    $this->actingAs($manager, 'tenant');

    $this->get('http://acme.localhost/databases/manage')->assertForbidden();
    $this->post('http://acme.localhost/databases', ['driver' => 'sqlite'])->assertForbidden();
    $this->put('http://acme.localhost/databases/'.$this->database->id.'/access', ['users' => [$manager->id]])->assertForbidden();
    $this->get('http://acme.localhost/databases')->assertForbidden();
    expect(Gate::forUser($manager)->allows('select', $this->database))->toBeFalse();
});

it('lets admins provision a database and grants its creator access', function () {
    $this->post('http://acme.localhost/databases', ['driver' => 'sqlite', 'name' => 'Branch', 'is_default' => true])
        ->assertRedirect('http://acme.localhost/databases/create');

    $database = $this->tenant->operationalDatabases()->where('name', 'Branch')->firstOrFail();
    expect($database->is_default)->toBeTrue()
        ->and($this->database->fresh()->is_default)->toBeFalse()
        ->and($this->admin->canAccessDatabase($database))->toBeTrue();
});

it('uses the centrally configured tenant driver regardless of submitted driver values', function (array $input) {
    $this->post('http://acme.localhost/databases', $input + ['name' => 'Automatic', 'copy_mode' => 'empty'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->tenant->operationalDatabases()->where('name', 'Automatic')->firstOrFail()->driver)
        ->toBe($this->tenant->fresh()->operational_database_driver);
})->with(['omitted' => [[]], 'different' => [['driver' => 'mysql']], 'invalid' => [['driver' => 'invalid']]]);

it('lets admins replace and revoke grants and enforces revocation on subsequent requests', function () {
    $role = Role::firstOrCreate(['name' => 'reader']);
    $role->permissions()->attach(Permission::where('name', 'materials.view')->firstOrFail());
    $this->reader->roles()->attach($role);
    $url = 'http://acme.localhost/databases/'.$this->database->id.'/access';
    $this->put($url, ['users' => [$this->reader->id]])->assertRedirect();

    $this->actingAs($this->reader, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $this->database->id])->assertForbidden();
    $this->get('http://acme.localhost/materials')->assertOk();

    $this->actingAs($this->admin, 'tenant')->put($url, ['users' => []])->assertRedirect();
    expect($this->reader->canAccessDatabase($this->database))->toBeFalse();

    $this->actingAs($this->reader, 'tenant')->withSession([RequireOperationalDatabase::SESSION_KEY => $this->database->id])
        ->get('http://acme.localhost/materials')->assertForbidden()
        ->assertSessionMissing(RequireOperationalDatabase::SESSION_KEY);
    $this->actingAs($this->reader, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $this->database->id])->assertForbidden();
});

it('keeps tenant management reachable with no default or operational database', function () {
    $this->database->delete();
    $this->get('http://acme.localhost/databases/manage')->assertOk();
});

it('denies central users tenant database management policies', function () {
    $central = create_central_user();
    expect(Gate::forUser($central)->allows('databases.create'))->toBeFalse()
        ->and(Gate::forUser($central)->allows('updateAccess', $this->database))->toBeFalse();
});

it('rejects foreign databases primary databases and users outside the tenant', function () {
    $other = create_tenant_with_domain('globex.localhost');
    $foreign = create_operational_database($other);
    foreach ([$foreign, $this->tenant->primaryDatabase()] as $database) {
        $this->put('http://acme.localhost/databases/'.$database->id.'/access', ['users' => [$this->reader->id]])->assertNotFound();
    }
    $this->put('http://acme.localhost/databases/'.$this->database->id.'/access', ['users' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV']])
        ->assertSessionHasErrors('users.0');
    expect(UserDatabaseAccess::count())->toBe(0);
});

it('never permits a granted inactive database to be selected', function () {
    grant_operational_database_access($this->reader, $this->database);
    $this->database->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->actingAs($this->reader, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $this->database->id])->assertForbidden();
});

it('rejects duplicate names and preserves plan limits during tenant provisioning', function () {
    $this->post('http://acme.localhost/databases', ['driver' => 'sqlite', 'name' => $this->database->name])
        ->assertSessionHasErrors('name');

    $this->tenant->currentPlan()->update(['limits_json' => ['max_operational_databases' => 1]]);
    $this->post('http://acme.localhost/databases', ['driver' => 'sqlite', 'name' => 'Over limit'])
        ->assertSessionHasErrors('database');

    expect($this->tenant->operationalDatabases()->count())->toBe(1);
});

it('preserves grants outside the edited user page', function () {
    grant_operational_database_access($this->reader, $this->database);
    grant_operational_database_access($this->admin, $this->database);
    $this->put('http://acme.localhost/databases/'.$this->database->id.'/access', [
        'scope' => [$this->admin->id], 'users' => [],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->reader->canAccessDatabase($this->database))->toBeTrue()
        ->and($this->admin->canAccessDatabase($this->database))->toBeFalse();
});

it('rejects grants outside the submitted page scope', function () {
    $this->put('http://acme.localhost/databases/'.$this->database->id.'/access', [
        'scope' => [$this->admin->id], 'users' => [$this->reader->id],
    ])->assertSessionHasErrors('users');
    expect($this->reader->canAccessDatabase($this->database))->toBeFalse();
});

it('bounds the access matrix to five databases and twenty five users', function () {
    App\Models\Primary\User::factory()->count(28)->create();
    $this->get('http://acme.localhost/databases/manage')->assertOk()
        ->assertViewHas('users', fn ($users) => $users->count() === 25 && $users->total() === 30)
        ->assertViewHas('databases', fn ($databases) => $databases->perPage() === 5);
});
