<?php

declare(strict_types=1);

use App\Models\Primary\TenantSetting;

/*
|--------------------------------------------------------------------------|
| Tenant appearance setting — the `primary_color` the tenant layout uses   |
| for its `--color-primary` theming variable.                              |
|--------------------------------------------------------------------------|
*/

beforeEach(function () {
    $this->acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->acme);
    $this->user = create_tenant_user();
    $this->baseUrl = 'http://acme.localhost';
});

it('stores a valid primary colour setting', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])
        ->assertRedirect($this->baseUrl.'/settings')
        ->assertSessionHas('status');

    expect(TenantSetting::query()->where('key', 'primary_color')->value('value'))->toBe('#123456');
});

it('renders the stored primary colour as the layout css variable', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => '#123456'])
        ->assertRedirect();

    // #123456 → "18 52 86".
    $this->actingAs($this->user, 'tenant')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('--color-primary: 18 52 86', false);
});

it('falls back to the default primary colour when none is stored', function () {
    // Default indigo-700 (#4338ca) → "67 56 202".
    $this->actingAs($this->user, 'tenant')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('--color-primary: 67 56 202', false);
});

it('rejects an invalid primary colour', function () {
    $this->actingAs($this->user, 'tenant')
        ->put($this->baseUrl.'/settings', ['primary_color' => 'tomato'])
        ->assertSessionHasErrors('primary_color');

    expect(TenantSetting::query()->where('key', 'primary_color')->exists())->toBeFalse();
});
