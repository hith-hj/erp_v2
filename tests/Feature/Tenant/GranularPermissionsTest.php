<?php

declare(strict_types=1);

use App\Actions\Databases\CreateManagedOperationalDatabase;
use App\Actions\Databases\SelectOperationalDatabase;
use App\Actions\Settings\UpdateAppearanceSetting;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Services\Database\DatabaseMigrator;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('granular.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->user = create_tenant_user();
    $this->actingAs($this->user, 'tenant');
    $this->base = 'http://granular.localhost';
});

it('grants only the selected operation and its implied read permission', function (string $name, bool $direct) {
    $permission = Permission::where('name', $name)->firstOrFail();
    if ($direct) {
        $this->user->permissions()->attach($permission);
    } else {
        $role = Role::create(['name' => 'delegate']);
        $role->permissions()->attach($permission);
        $this->user->roles()->attach($role);
    }
    foreach (['databases.view', 'databases.create', 'databases.copy', 'databases.select', 'databases.manage-access', 'settings.view', 'settings.update'] as $ability) {
        $expected = $ability === $name
            || ($ability === 'databases.view' && str_starts_with($name, 'databases.'))
            || ($ability === 'settings.view' && $name === 'settings.update');
        expect(Gate::forUser($this->user)->allows($ability))->toBe($expected, $ability);
    }
    expect(Gate::forUser($this->user)->allows('manage-users'))->toBeFalse()
        ->and(Gate::forUser($this->user)->allows('databases.delete'))->toBeFalse();
})->with(['databases.view', 'databases.create', 'databases.copy', 'databases.select', 'databases.manage-access', 'settings.view', 'settings.update'])->with([true, false]);

it('lets database viewers list grants without selection creation or access controls', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.view')->firstOrFail());
    grant_operational_database_access($this->user, $this->database);
    $this->get($this->base.'/databases')->assertOk()->assertSee($this->database->name)
        ->assertDontSee('Activate database')->assertDontSee('Provision database')->assertDontSee('Database access control');
    $this->get($this->base.'/databases/create')->assertForbidden();
    $this->get($this->base.'/databases/manage')->assertForbidden();
    $this->post($this->base.'/databases', ['driver' => 'sqlite'])->assertForbidden();
    $this->post($this->base.'/databases/select', ['database' => $this->database->id])->assertForbidden();
    $this->put($this->base.'/databases/'.$this->database->id.'/access', ['users' => [], 'scope' => []])->assertForbidden();
    expect(fn () => app(SelectOperationalDatabase::class)->handle($this->tenant, $this->user, $this->database->id))
        ->toThrow(AuthorizationException::class);
});

it('allows creation alone without exposing recipients or granting selection copy or access changes', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.create')->firstOrFail());
    $this->get($this->base.'/databases/create')->assertOk()->assertDontSee('name="is_default"', false)
        ->assertDontSee('name="copy_source"', false)->assertDontSee('name="grant_users[]"', false)
        ->assertViewHas('grantUsers', fn ($users) => $users->isEmpty());
    $payload = ['driver' => 'sqlite', 'name' => 'Created', 'copy_mode' => 'empty'];
    $this->post($this->base.'/databases', $payload)->assertRedirect()->assertSessionHasNoErrors();
    $created = $this->tenant->operationalDatabases()->where('name', 'Created')->firstOrFail();
    expect($created->is_default)->toBeFalse()->and($this->user->canAccessDatabase($created))->toBeTrue();
    foreach ([['is_default' => true], ['grant_mode' => 'all'], ['copy_mode' => 'exclude', 'copy_source' => $this->database->id]] as $extra) {
        $input = array_replace($payload, ['name' => 'Forbidden'], $extra);
        $this->post($this->base.'/databases', $input)->assertForbidden();
        expect(fn () => app(CreateManagedOperationalDatabase::class)->handle($this->user, $input))->toThrow(AuthorizationException::class);
    }
    expect($this->tenant->operationalDatabases()->count())->toBe(2);
});

it('allows workspace selection only with the selection permission and an explicit grant', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.select')->firstOrFail());
    $this->post($this->base.'/databases/select', ['database' => $this->database->id])->assertForbidden();
    grant_operational_database_access($this->user, $this->database);
    $this->post($this->base.'/databases/select', ['database' => $this->database->id])->assertRedirect();
    $this->get($this->base.'/databases/create')->assertForbidden();
    $this->get($this->base.'/databases/manage')->assertForbidden();
});

it('requires creation and copy permissions plus source access to copy a database', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.copy')->firstOrFail());
    $payload = ['driver' => 'sqlite', 'name' => 'Copied', 'copy_mode' => 'exclude', 'copy_source' => $this->database->id];
    $this->post($this->base.'/databases', $payload)->assertForbidden();
    $this->user->permissions()->attach(Permission::where('name', 'databases.create')->firstOrFail());
    $this->user->unsetRelations();
    $this->post($this->base.'/databases', $payload)->assertForbidden();
    app(DatabaseMigrator::class)->migrate($this->database);
    grant_operational_database_access($this->user, $this->database);
    $this->post($this->base.'/databases', $payload)->assertRedirect()->assertSessionHasNoErrors();
    expect($this->tenant->operationalDatabases()->where('name', 'Copied')->exists())->toBeTrue();
});

it('allows access managers to grant access without provisioning or switching databases', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.manage-access')->firstOrFail());
    $this->get($this->base.'/databases/manage')->assertOk()->assertDontSee('Provision database');
    $this->put($this->base.'/databases/'.$this->database->id.'/access', ['users' => [$this->user->id], 'scope' => [$this->user->id]])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->user->canAccessDatabase($this->database))->toBeTrue();
    $this->post($this->base.'/databases/select', ['database' => $this->database->id])->assertForbidden();
    $this->post($this->base.'/databases', ['driver' => 'sqlite'])->assertForbidden();
});

it('provides read-only settings and independently permits settings updates', function () {
    $this->user->permissions()->attach(Permission::where('name', 'settings.view')->firstOrFail());
    $this->get($this->base.'/settings')->assertOk()->assertDontSee('Save appearance')->assertDontSee('name="primary_color"', false);
    $this->put($this->base.'/settings', ['primary_color' => '#123456'])->assertForbidden();
    expect(fn () => app(UpdateAppearanceSetting::class)->handle($this->user, 'primary_color', '#123456'))
        ->toThrow(AuthorizationException::class);
    $this->user->permissions()->sync([Permission::where('name', 'settings.update')->firstOrFail()->id]);
    $this->user->unsetRelations();
    $this->get($this->base.'/settings')->assertOk()->assertSee('Save appearance');
    $this->put($this->base.'/settings', ['primary_color' => '#123456'])->assertRedirect();
    expect(TenantSetting::where('key', 'primary_color')->value('value'))->toBe('#123456');
});

it('rejects a role granting all granular capabilities without wildcards', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $ids = Permission::where('name', 'not like', '%.*')->pluck('id')->all();
    $this->post($this->base.'/roles', ['name' => 'all-granular', 'permissions' => $ids])->assertSessionHasErrors('permissions');
    expect(Role::where('name', 'all-granular')->exists())->toBeFalse();
});

it('groups every assignable role permission with translated resource and action labels', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    Permission::firstOrCreate(['name' => 'unsupported.permission']);

    foreach (['en', 'ar'] as $locale) {
        $this->withSession(['locale' => $locale])->get($this->base.'/roles/create')
            ->assertOk()
            ->assertSee(__('permissions.resources.materials', [], $locale))
            ->assertSee(__('permissions.actions.*', [], $locale))
            ->assertDontSee('unsupported.permission')
            ->assertViewHas('permissionGroups', function ($groups) use ($locale) {
                expect($groups->flatten()->pluck('name')->sort()->values()->all())
                    ->toBe(collect(Permission::NAMES)->sort()->values()->all());
                foreach ($groups as $resource => $permissions) {
                    $key = str_starts_with($resource, 'documents.') ? 'permissions.document_kinds.'.mb_substr($resource, 10) : 'permissions.resources.'.$resource;
                    expect(trans()->has($key, $locale))->toBeTrue();
                    foreach ($permissions as $permission) {
                        expect(trans()->has('permissions.actions.'.Illuminate\Support\Str::afterLast($permission->name, '.'), $locale))->toBeTrue();
                    }
                }

                return true;
            });
    }
});

it('preserves an explicitly empty permission selection and shows role permission errors', function () {
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $role = Role::create(['name' => 'limited']);
    $permission = Permission::where('name', 'materials.view')->firstOrFail();
    $role->permissions()->attach($permission);

    $this->get($this->base.'/roles/'.$role->id.'/edit')->assertOk()
        ->assertSee('id="permission-'.$permission->id.'"', false);
    $this->from($this->base.'/roles/'.$role->id.'/edit')
        ->put($this->base.'/roles/'.$role->id, ['name' => 'invalid name'])
        ->assertSessionHasErrors('name')->assertSessionHasInput('name', 'invalid name');
    $response = $this->get($this->base.'/roles/'.$role->id.'/edit')->assertOk();
    expect($response->getContent())->not->toMatch('/id="permission-'.preg_quote($permission->id, '/').'"[^>]*checked/s');

    $this->from($this->base.'/roles/create')->post($this->base.'/roles', [
        'name' => 'all', 'permissions' => Permission::pluck('id')->all(),
    ])->assertSessionHasErrors('permissions');
    $this->get($this->base.'/roles/create')->assertOk()->assertSee('role="alert"', false);
});
