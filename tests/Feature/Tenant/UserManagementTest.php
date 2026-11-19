<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Services\Database\TenantConnectionManager;
use App\Services\Users\TenantUserAdministration;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    $this->tenant->currentPlan()->update(['limits_json' => array_merge(
        $this->tenant->currentPlan()->limits_json,
        ['max_users_allowed' => 100],
    )]);
    create_tenant_primary_database($this->tenant);
    $this->database = create_operational_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->admin = create_tenant_user('admin@acme.test');
    $this->adminRole = Role::where('name', 'admin')->firstOrFail();
    $this->admin->roles()->attach($this->adminRole);
    $this->employee = create_tenant_user('employee@acme.test');
    $this->actingAs($this->admin, 'tenant');
    $this->base = 'http://acme.localhost';
});

function tenantUserPayload(User $user, array $extra = []): array
{
    return array_merge(['name' => $user->name, 'email' => $user->email, 'roles' => [], 'permissions' => []], $extra);
}

it('renders user and role management in Arabic including filters hints and feedback', function () {
    $this->withSession(['locale' => 'ar'])->get($this->base.'/users')->assertOk()
        ->assertSee('lang="ar" dir="rtl"', false)->assertSee('المستخدمون')->assertSee('جميع المستخدمين الحاليين')
        ->assertDontSee('All current users');
    $this->get($this->base.'/roles/create')->assertOk()->assertSee('دور جديد')
        ->assertSee('استخدم أحرفاً لاتينية صغيرة')->assertDontSee('Use lowercase letters');
    $this->get($this->base.'/users/'.$this->employee->id)->assertOk()
        ->assertSee('سجل التدقيق')->assertSee('إجراءات نفذها هذا المستخدم أو تتعلق به');
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee))
        ->assertRedirect()->assertSessionHas('status', 'تم تحديث المستخدم.');
    expect(app()->getLocale())->toBe('en');
});

it('serves user and role screens without requiring an operational database grant', function () {
    foreach (['/users', '/users/create', '/users/'.$this->employee->id, '/users/'.$this->employee->id.'/edit', '/users/'.$this->employee->id.'/databases', '/roles', '/roles/create', '/roles/'.$this->adminRole->id.'/edit'] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    $this->get($this->base.'/dashboard')->assertSee('Users')->assertSee('Roles and permissions');
    $this->database->delete();
    $this->get($this->base.'/users')->assertOk();
});

it('creates a user with tenant local roles and additional permissions and a secret free audit entry', function () {
    $role = fixture_role('user');
    $permission = Permission::where('name', 'materials.view')->firstOrFail();
    $this->post($this->base.'/users', [
        'name' => 'New employee', 'email' => 'new@acme.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'roles' => [$role->id], 'permissions' => [$permission->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $user = User::where('email', 'new@acme.test')->firstOrFail();
    expect($user->is_active)->toBeTrue()->and(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->hasRole('user'))->toBeTrue()->and($user->hasPermission('materials.view'))->toBeTrue()
        ->and($user->hasPermission('materials.create'))->toBeFalse()->and($user->databases()->count())->toBe(0);
    $audit = ActivityLog::where('actionable_id', $user->id)->firstOrFail();
    expect($audit->action_type)->toBe('user.created')->and($audit->actor_id)->toBe($this->admin->id)
        ->and(json_encode($audit->new_values))->not->toContain('password123')->not->toContain($user->password);
});

it('updates account details and replaces roles and permissions while preserving a blank password', function () {
    $this->employee->roles()->attach(fixture_role('manager'));
    $permission = Permission::where('name', 'materials.view')->firstOrFail();
    $this->employee->permissions()->attach($permission);
    $hash = $this->employee->password;
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, [
        'name' => 'Updated employee', 'password' => '',
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $user = $this->employee->fresh();
    expect($user->name)->toBe('Updated employee')->and($user->password)->toBe($hash)
        ->and($user->roles()->count())->toBe(0)->and($user->permissions()->count())->toBe(0);
});

it('validates duplicate email invalid role and mismatched passwords', function () {
    $this->post($this->base.'/users', [
        'name' => 'Bad input', 'email' => $this->admin->email, 'roles' => ['not-a-role'],
        'password' => 'short', 'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['email', 'roles.0', 'password']);
    expect(User::count())->toBe(2);
});

it('denies every administration action to non admins even with wildcard user permissions', function () {
    $this->employee->permissions()->attach(Permission::firstOrCreate(['name' => 'users.*']));
    $this->actingAs($this->employee->fresh(), 'tenant');
    foreach (['/users', '/users/create', '/users/'.$this->admin->id, '/users/'.$this->admin->id.'/databases', '/roles'] as $path) {
        $this->get($this->base.$path)->assertForbidden();
    }
    $this->post($this->base.'/users', [])->assertForbidden();
    $this->put($this->base.'/users/'.$this->admin->id, [])->assertForbidden();
    $this->patch($this->base.'/users/'.$this->admin->id.'/status', ['is_active' => false])->assertForbidden();
    $this->delete($this->base.'/users/'.$this->admin->id)->assertForbidden();
    $this->put($this->base.'/users/'.$this->admin->id.'/databases', [])->assertForbidden();
    $this->post($this->base.'/roles', [])->assertForbidden();
    $this->get($this->base.'/dashboard')->assertDontSee('Roles and permissions');
});

it('suspends and activates an employee and revokes only their tenant sessions', function () {
    $table = config('session.tables.tenant');
    foreach ([['own', $this->tenant->id, $this->employee->id], ['admin', $this->tenant->id, $this->admin->id], ['foreign', '01ARZ3NDEKTSV4RRFFQ69G5FAV', $this->employee->id]] as [$id, $tenant, $user]) {
        DB::connection(config('session.connections.tenant'))->table($table)->insert([
            'id' => $id, 'tenant_id' => $tenant, 'user_id' => $user, 'payload' => '', 'last_activity' => time(),
        ]);
    }
    $url = $this->base.'/users/'.$this->employee->id.'/status';
    $this->patch($url, ['is_active' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->fresh()->is_active)->toBeFalse();
    $rows = DB::connection(config('session.connections.tenant'))->table($table)->pluck('id')->all();
    expect($rows)->not->toContain('own')->toContain('admin')->toContain('foreign');
    $this->patch($url, ['is_active' => true])->assertRedirect();
    expect($this->employee->fresh()->is_active)->toBeTrue();
});

it('blocks suspended login and terminates an already authenticated suspended account', function () {
    $this->employee->is_active = false;
    $this->employee->save();
    auth('tenant')->logout();
    $this->post($this->base.'/login', ['email' => $this->employee->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest('tenant');
    $this->actingAs($this->employee, 'tenant')->get($this->base.'/dashboard')->assertRedirect($this->base.'/login');
    $this->assertGuest('tenant');
});

it('allows activated accounts to log in again', function () {
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => false])->assertRedirect();
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => true])->assertRedirect();
    auth('tenant')->logout();
    $this->post($this->base.'/login', ['email' => $this->employee->email, 'password' => 'password'])->assertRedirect($this->base.'/dashboard');
    $this->assertAuthenticatedAs($this->employee->fresh(), 'tenant');
});

it('prevents self suspension deletion and removal of the administrator role', function () {
    $this->patch($this->base.'/users/'.$this->admin->id.'/status', ['is_active' => false])->assertSessionHasErrors('user');
    $this->delete($this->base.'/users/'.$this->admin->id)->assertSessionHasErrors('user');
    $this->put($this->base.'/users/'.$this->admin->id, tenantUserPayload($this->admin))->assertSessionHasErrors('user');
    expect($this->admin->fresh()->is_active)->toBeTrue()->and($this->admin->fresh()->hasRole('admin'))->toBeTrue();
});

it('allows another administrator to be demoted without losing the last active admin', function () {
    $this->employee->roles()->attach($this->adminRole);
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee))->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->fresh()->hasRole('admin'))->toBeFalse()->and($this->admin->fresh()->hasRole('admin'))->toBeTrue();
});

it('assigns and revokes databases on a page without touching other grants', function () {
    $other = create_operational_database($this->tenant, ['name' => 'Other', 'is_default' => false]);
    grant_operational_database_access($this->employee, $other);
    $url = $this->base.'/users/'.$this->employee->id.'/databases';
    $this->put($url, ['scope' => [$this->database->id], 'databases' => [$this->database->id]])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->canAccessDatabase($this->database))->toBeTrue()->and($this->employee->canAccessDatabase($other))->toBeTrue();
    $this->put($url, ['scope' => [$this->database->id]])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->canAccessDatabase($this->database))->toBeFalse()->and($this->employee->canAccessDatabase($other))->toBeTrue();
    expect(ActivityLog::where('actionable_id', $this->employee->id)->where('action_type', 'user.database-access-updated')->count())->toBe(2);
});

it('rejects inactive new grants but allows revoking an existing inactive grant', function () {
    $url = $this->base.'/users/'.$this->employee->id.'/databases';
    $this->database->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->put($url, ['scope' => [$this->database->id], 'databases' => [$this->database->id]])->assertSessionHasErrors('databases');
    grant_operational_database_access($this->employee, $this->database);
    $this->put($url, ['scope' => [$this->database->id], 'databases' => []])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->databases()->count())->toBe(0);
});

it('rejects foreign primary out of scope and missing scope database edits', function () {
    $foreignTenant = create_tenant_with_domain('globex.localhost');
    $foreign = create_operational_database($foreignTenant);
    $url = $this->base.'/users/'.$this->employee->id.'/databases';
    foreach ([$foreign->id, $this->tenant->primaryDatabase()->id] as $id) {
        $this->put($url, ['scope' => [$id], 'databases' => [$id]])->assertSessionHasErrors('scope.0');
    }
    $this->put($url, ['scope' => [], 'databases' => [$this->database->id]])->assertSessionHasErrors('scope');
    $other = create_operational_database($this->tenant, ['name' => 'Other', 'is_default' => false]);
    $this->put($url, ['scope' => [$other->id], 'databases' => [$this->database->id]])->assertSessionHasErrors('databases');
});

it('deletes a user revokes their grants and preserves their audit history', function () {
    grant_operational_database_access($this->employee, $this->database);
    $this->employee->roles()->attach(fixture_role('user'));
    $this->delete($this->base.'/users/'.$this->employee->id)->assertRedirect();
    expect(User::find($this->employee->id))->toBeNull()
        ->and(User::withTrashed()->findOrFail($this->employee->id)->trashed())->toBeTrue()
        ->and($this->employee->databases()->count())->toBe(0)->and($this->employee->roles()->count())->toBe(0);
    $this->get($this->base.'/users/'.$this->employee->id)->assertOk()->assertSee('user.deleted');
    $this->get($this->base.'/users?status=deleted')->assertOk()->assertSee($this->employee->email);
    $this->get($this->base.'/users/'.$this->employee->id.'/edit')->assertNotFound();
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => true])->assertNotFound();
});

it('rolls back changes when the administration audit cannot be written', function () {
    DB::connection('primary')->statement('DROP TABLE activity_log');
    try {
        app(TenantUserAdministration::class)->save($this->admin, $this->employee, tenantUserPayload($this->employee, ['name' => 'Must roll back']));
        $this->fail('Expected audit failure.');
    } catch (Illuminate\Database\QueryException) {
        expect($this->employee->fresh()->name)->toBe($this->employee->name);
    }
});

it('includes user performed operations in the audit view and isolates unrelated entries', function () {
    foreach ([[$this->employee->id, 'performed-by-employee'], [$this->admin->id, 'unrelated-admin-operation']] as [$actor, $action]) {
        $log = new ActivityLog;
        $log->fill(['action_type' => $action, 'actionable_type' => 'test-record', 'actionable_id' => 'record', 'actor_id' => $actor]);
        $log->created_at = now();
        $log->save();
    }
    $this->get($this->base.'/users/'.$this->employee->id)->assertOk()->assertSee('performed-by-employee')->assertDontSee('unrelated-admin-operation');
});

it('creates edits and deletes custom roles and their permission grants', function () {
    $permission = Permission::where('name', 'materials.view')->firstOrFail();
    $this->post($this->base.'/roles', ['name' => 'reader', 'permissions' => [$permission->id]])->assertRedirect()->assertSessionHasNoErrors();
    $role = Role::where('name', 'reader')->firstOrFail();
    $this->employee->roles()->attach($role);
    expect($this->employee->fresh()->hasPermission('materials.view'))->toBeTrue();
    $this->delete($this->base.'/roles/'.$role->id)->assertSessionHasErrors('role');
    $this->put($this->base.'/roles/'.$role->id, ['name' => 'reader', 'permissions' => []])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->fresh()->hasPermission('materials.view'))->toBeFalse();
    $this->employee->roles()->detach($role);
    $this->delete($this->base.'/roles/'.$role->id)->assertRedirect()->assertSessionHasNoErrors();
    expect(Role::find($role->id))->toBeNull();
});

it('protects the administrator role against renaming permission replacement and deletion', function () {
    $this->put($this->base.'/roles/'.$this->adminRole->id, ['name' => 'renamed', 'permissions' => []])->assertSessionHasErrors('role');
    $this->delete($this->base.'/roles/'.$this->adminRole->id)->assertSessionHasErrors('role');
    expect($this->adminRole->fresh()->name)->toBe('admin');
});

it('rejects custom roles with all permissions including equivalent wildcard grants', function () {
    foreach ([Permission::pluck('id')->all(), Permission::where(fn ($query) => $query->where('name', 'like', '%.*')->orWhereIn('name', ['settings.update', 'users.export']))->pluck('id')->all(), Permission::where('name', 'not like', '%.*')->pluck('id')->all()] as $ids) {
        $this->post($this->base.'/roles', ['name' => 'duplicate-admin', 'permissions' => $ids])->assertSessionHasErrors('permissions');
        $role = fixture_role('manager');
        $before = $role->permissions()->pluck('permissions.id')->all();
        $this->put($this->base.'/roles/'.$role->id, ['name' => 'manager', 'permissions' => $ids])->assertSessionHasErrors('permissions');
        expect($role->permissions()->pluck('permissions.id')->all())->toBe($before);
    }
    expect(Role::where('name', 'duplicate-admin')->exists())->toBeFalse();
});

it('rejects a second administrator on user creation and promotion while allowing admin edits', function () {
    $this->post($this->base.'/users', [
        'name' => 'Extra admin', 'email' => 'extra-admin@acme.test', 'roles' => [$this->adminRole->id],
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('roles');
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, ['roles' => [$this->adminRole->id]]))
        ->assertSessionHasErrors('roles');
    $this->put($this->base.'/users/'.$this->admin->id, tenantUserPayload($this->admin, ['roles' => [$this->adminRole->id]]))
        ->assertSessionHasNoErrors();
    expect($this->adminRole->users()->count())->toBe(1)->and(User::count())->toBe(2);
});

it('rejects repeated administrator provisioning even when the plan has capacity', function () {
    $dto = new App\DTO\CreateTenantDTO('Acme', 'acme.localhost', 'another-admin@acme.test', 'password123');
    expect(fn () => app(App\Actions\Users\CreateTenantAdmin::class)->handle($dto, $this->tenant))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'Only one administrator');
    expect($this->adminRole->users()->count())->toBe(1)->and(User::count())->toBe(2);
});

it('does not expose users from another tenant', function () {
    $otherTenant = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($otherTenant);
    $foreign = create_tenant_user('foreign@globex.test');
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    $this->get($this->base.'/users/'.$foreign->id)->assertNotFound();
    $this->get($this->base.'/users')->assertDontSee('foreign@globex.test');
    $this->put($this->base.'/users/'.$foreign->id, tenantUserPayload($this->employee))->assertNotFound();
});

it('revokes database access for suspended accounts without discarding dormant grants', function () {
    grant_operational_database_access($this->employee, $this->database);
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => false])->assertRedirect();
    expect($this->employee->fresh()->canAccessDatabase($this->database))->toBeFalse()
        ->and($this->employee->databases()->count())->toBe(1);
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => true])->assertRedirect();
    expect($this->employee->fresh()->canAccessDatabase($this->database))->toBeTrue();
});

it('resets a password and removes sessions without exposing secrets in audit history', function () {
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, [
        'password' => 'new-password123', 'password_confirmation' => 'new-password123',
    ]))->assertRedirect()->assertSessionHasNoErrors();
    expect(Hash::check('new-password123', $this->employee->fresh()->password))->toBeTrue();
    $audit = ActivityLog::where('actionable_id', $this->employee->id)->firstOrFail();
    expect($audit->new_values['password_changed'])->toBeTrue()
        ->and(json_encode($audit->toArray()))->not->toContain('new-password123')->not->toContain($this->employee->fresh()->password);
});

it('rejects malformed role names and unknown permissions without changing roles', function () {
    $before = Role::orderBy('id')->pluck('name', 'id')->all();
    $this->post($this->base.'/roles', ['name' => ['invalid'], 'permissions' => ['invalid']])
        ->assertSessionHasErrors(['name', 'permissions.0']);
    expect(Role::orderBy('id')->pluck('name', 'id')->all())->toBe($before);
});

it('hides and rejects retired and unsupported permission grants', function () {
    foreach (['users.*', 'databases.archive', 'databases.delete', 'unsupported.operation'] as $name) {
        $permission = Permission::firstOrCreate(['name' => $name]);
        $this->get($this->base.'/roles/create')->assertOk()->assertDontSee($name);
        $this->get($this->base.'/users/create')->assertOk()->assertDontSee($name);
        $this->post($this->base.'/roles', ['name' => 'retired-grant', 'permissions' => [$permission->id]])
            ->assertSessionHasErrors('permissions.0');
        $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, ['permissions' => [$permission->id]]))
            ->assertSessionHasErrors('permissions.0');
    }
    expect($this->employee->permissions()->count())->toBe(0)
        ->and(Role::where('name', 'retired-grant')->exists())->toBeFalse();
});

it('escapes employee names and audit values in rendered screens', function () {
    $name = '<script>alert(1)</script>';
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, ['name' => $name]))->assertRedirect();
    $this->get($this->base.'/users/'.$this->employee->id)->assertOk()->assertSee($name)->assertDontSee($name, false);
});

it('paginates employees and filters the account list', function () {
    User::factory()->count(27)->create();
    $this->get($this->base.'/users')->assertOk()->assertViewHas('users', fn ($users) => $users->count() === 25 && $users->total() === 29);
    $this->get($this->base.'/users?search=employee%40acme.test')->assertOk()
        ->assertViewHas('users', fn ($users) => $users->total() === 1);
});

it('counts administrators and inactive accounts when enforcing the user cap', function (int $cap, bool $allowed) {
    $subscription = $this->tenant->currentSubscription();
    $subscription->update(['overrides_json' => ['max_users_allowed' => $cap]]);
    $this->employee->is_active = false;
    $this->employee->save();

    $response = $this->post($this->base.'/users', [
        'name' => 'Limited user', 'email' => 'limited@acme.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ]);
    if ($allowed) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertSessionHasErrors('user');
    }
    expect(User::count())->toBe($allowed ? 3 : 2);
})->with([[0, false], [1, false], [2, false], [3, true]]);

it('keeps existing accounts usable after a downgrade and frees capacity only on deletion', function () {
    $this->tenant->currentSubscription()->update(['overrides_json' => ['max_users_allowed' => 1]]);
    $this->get($this->base.'/users')->assertOk();
    $this->put($this->base.'/users/'.$this->employee->id, tenantUserPayload($this->employee, ['name' => 'Still editable']))
        ->assertSessionHasNoErrors();
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => false])->assertSessionHasNoErrors();
    $this->patch($this->base.'/users/'.$this->employee->id.'/status', ['is_active' => true])->assertSessionHasNoErrors();

    $this->tenant->currentSubscription()->update(['overrides_json' => ['max_users_allowed' => 2]]);
    $this->delete($this->base.'/users/'.$this->employee->id)->assertSessionHasNoErrors();
    $this->post($this->base.'/users', [
        'name' => 'Replacement', 'email' => 'replacement@acme.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasNoErrors();
    expect(User::count())->toBe(2)->and(User::withTrashed()->count())->toBe(3);
});

it('enforces inherited user limits with subscription overrides and live extensions', function () {
    $parent = App\Models\Central\Plan::factory()->create(['limits_json' => ['max_users_allowed' => 1]]);
    $child = App\Models\Central\Plan::factory()->create(['parent_id' => $parent->id, 'limits_json' => []]);
    $manager = app(App\Services\Plans\SubscriptionManager::class);
    $manager->assign($this->tenant, $child, overrides: ['max_users_allowed' => 2]);
    $manager->extendLimit($this->tenant, 'max_users_allowed', 1);

    $payload = ['name' => 'Extra', 'email' => 'extra@acme.test', 'password' => 'password123', 'password_confirmation' => 'password123'];
    $this->post($this->base.'/users', $payload)->assertSessionHasNoErrors();
    $payload['email'] = 'over-cap@acme.test';
    $this->post($this->base.'/users', $payload)->assertSessionHasErrors('user');
    expect(User::count())->toBe(3);
});

it('applies the user cap to administrator creation during provisioning', function () {
    $this->tenant->currentSubscription()->update(['overrides_json' => ['max_users_allowed' => 2]]);
    $dto = new App\DTO\CreateTenantDTO('Acme', 'acme.localhost', 'another-admin@acme.test', 'password123');
    expect(fn () => app(App\Actions\Users\CreateTenantAdmin::class)->handle($dto, $this->tenant))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect(User::count())->toBe(2)->and(User::where('email', 'another-admin@acme.test')->exists())->toBeFalse();
});

it('inherits the user ceiling from a parent plan', function () {
    $parent = App\Models\Central\Plan::factory()->create(['limits_json' => ['max_users_allowed' => 2]]);
    $child = App\Models\Central\Plan::factory()->create(['parent_id' => $parent->id, 'limits_json' => []]);
    app(App\Services\Plans\SubscriptionManager::class)->assign($this->tenant, $child);
    $this->post($this->base.'/users', [
        'name' => 'Extra', 'email' => 'extra@acme.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('user');
    expect(User::count())->toBe(2);
});

it('defaults to one user when no plan or subscription declares a user limit', function () {
    $plan = $this->tenant->currentPlan();
    $limits = $plan->limits_json;
    unset($limits['max_users_allowed']);
    $plan->update(['limits_json' => $limits]);
    $this->employee->delete();

    expect(app(App\Services\Plans\PlanResolver::class)->resolve($this->tenant)->limit('max_users_allowed'))->toBe(1);
    $this->post($this->base.'/users', [
        'name' => 'Extra', 'email' => 'extra@acme.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('user');
    expect(User::count())->toBe(1);
});

it('preserves typed employee contacts on create update export and own profile', function () {
    $this->post($this->base.'/users', [
        'name' => 'Contact employee', 'email' => 'contact@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
        'phone_number' => '+963 111', 'phone_number_secondary' => '+963 222', 'address' => 'Office address',
        'roles' => [], 'permissions' => [],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $employee = User::where('email', 'contact@example.test')->sole();
    expect($employee->profile->phone_number)->toBe('+963 111')->and($employee->profile->address)->toBe('Office address');
    $this->get($this->base.'/users/'.$employee->id)->assertOk()->assertSee('Office address');
    $this->put($this->base.'/users/'.$employee->id, tenantUserPayload($employee, ['phone_number' => null, 'address' => 'New address']))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($employee->fresh()->profile->phone_number)->toBeNull()
        ->and($employee->fresh()->profile->phone_number_secondary)->toBe('+963 222')
        ->and($employee->fresh()->profile->address)->toBe('New address');
    expect($this->get($this->base.'/users/export?search=contact@example.test')->assertOk()->streamedContent())
        ->toContain('+963 222', 'New address');
    $this->actingAs($employee->fresh(), 'tenant')->get($this->base.'/profile')->assertOk()->assertSee('New address');
    $this->put($this->base.'/users/'.$employee->id, tenantUserPayload($employee, ['address' => 'Forged address']))->assertForbidden();
});
