<?php

declare(strict_types=1);

use App\Actions\Settings\UpdateAppearanceSetting;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;

/*
|--------------------------------------------------------------------------|
| Tenant appearance setting — the `primary_color` the tenant layout uses   |
| for its `--color-primary` theming variable.                              |
|--------------------------------------------------------------------------|
*/

beforeEach(function () {
    $this->acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->acme);
    $this->seed(RbacSeeder::class);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $this->baseUrl = 'http://acme.localhost';
});

it('denies employees access to tenant settings and keeps settings out of their navigation', function () {
    $employee = create_tenant_user('employee@acme.test');
    $this->actingAs($employee, 'tenant')->get($this->baseUrl.'/settings')->assertForbidden();
    $this->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])->assertForbidden();
    $this->put($this->baseUrl.'/settings/money', ['money_decimal_places' => 2])->assertForbidden();
    $this->put($this->baseUrl.'/settings/regional', ['default_locale' => 'ar', 'timezone' => 'Asia/Damascus'])->assertForbidden();
    $this->get($this->baseUrl.'/dashboard')->assertOk()->assertDontSee('href="'.$this->baseUrl.'/settings"', false);
    expect(TenantSetting::where('key', 'primary_color')->exists())->toBeFalse();
    expect(fn () => app(UpdateAppearanceSetting::class)->handle($employee, 'primary_color', '#123456'))
        ->toThrow(AuthorizationException::class);
});

it('uses the tenant default language until the user selects another language', function () {
    $settings = $this->baseUrl.'/settings';
    $this->actingAs($this->user, 'tenant')->put($settings.'/regional', ['default_locale' => 'ar', 'timezone' => 'invalid'])
        ->assertSessionHasErrors('timezone');
    $this->put($settings.'/regional', ['default_locale' => 'ar', 'timezone' => 'Asia/Damascus'])
        ->assertRedirect($settings)->assertSessionHasNoErrors();
    $this->get($settings)->assertOk()->assertSee('lang="ar"', false)->assertSee('value="Asia/Damascus" selected', false);
    $this->post($this->baseUrl.'/locale', ['locale' => 'en', 'return_to' => '/settings'])->assertRedirect();
    $this->get($settings)->assertOk()->assertSee('lang="en"', false);
});

it('allows settings management through a role or a direct grant without granting administration', function (bool $direct) {
    $employee = create_tenant_user('settings@acme.test');
    $permission = Permission::where('name', 'settings.update')->firstOrFail();
    if ($direct) {
        $employee->permissions()->attach($permission);
    } else {
        $role = Role::create(['name' => 'settings-manager']);
        $role->permissions()->attach($permission);
        $employee->roles()->attach($role);
    }
    $this->actingAs($employee, 'tenant')->get($this->baseUrl.'/settings')->assertOk();
    $this->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])->assertRedirect();
    $this->get($this->baseUrl.'/users')->assertForbidden();
    $this->get($this->baseUrl.'/databases/manage')->assertForbidden();
    expect(TenantSetting::where('key', 'primary_color')->value('value'))->toBe('#123456');
})->with([true, false]);

it('stores a valid primary colour setting', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])
        ->assertRedirect($this->baseUrl.'/settings')
        ->assertSessionHas('status');

    expect(TenantSetting::query()->where('key', 'primary_color')->value('value'))->toBe('#123456');
});

it('stores and validates the tenant money display precision', function () {
    $url = $this->baseUrl.'/settings';
    $this->actingAs($this->user, 'tenant')->get($url)->assertOk()->assertSee('Money decimal places');
    $this->put($url.'/money', ['money_decimal_places' => 9])->assertSessionHasErrors('money_decimal_places');
    $this->put($url.'/money', ['money_decimal_places' => 0])->assertRedirect($url)->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSee('value="0" selected', false)->assertSee('1235')
        ->assertSee('x-data="{ places: 0', false)->assertDontSee('@js(', false);
    expect(TenantSetting::query()->where('key', 'money_decimal_places')->value('value'))->toBe('0');
});

it('shows preferences and previews without forms to users with read-only settings access', function () {
    $employee = create_tenant_user('settings-viewer@acme.test');
    $employee->permissions()->attach(Permission::where('name', 'settings.view')->sole());

    $this->actingAs($employee, 'tenant')->get($this->baseUrl.'/settings')->assertOk()
        ->assertSee('Money decimal places')->assertSee('1234.568')->assertSee('Colour preview')->assertSee('#4338CA')
        ->assertDontSee('Save money display')->assertDontSee('Save appearance');
});

it('renders the stored primary colour as the layout css variable', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])
        ->assertRedirect();

    // #123456 → "18 52 86".
    $this->actingAs($this->user, 'tenant')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('--primary-rgb: 18 52 86', false);
});

it('falls back to the default primary colour when none is stored', function () {
    // Default indigo-700 (#4338ca) → "67 56 202".
    $this->actingAs($this->user, 'tenant')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('--primary-rgb: 67 56 202', false);
});

it('rejects an invalid primary colour', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => 'tomato'])
        ->assertSessionHasErrors('primary_color');

    expect(TenantSetting::query()->where('key', 'primary_color')->exists())->toBeFalse();
});
