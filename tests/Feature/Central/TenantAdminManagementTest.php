<?php

declare(strict_types=1);

use App\Models\Primary\Role;
use App\Services\Tenancy\TenantSessionManager;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->tenantAdmin = create_tenant_user('owner@acme.test');
    $this->tenantAdmin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $this->operator = create_central_user();
    $this->url = 'http://'.central_host().'/tenants/'.$this->tenant->id.'/admins';
});

it('shows only tenant admins without exposing hashes or changing connection context', function () {
    $reader = create_tenant_user('reader@acme.test');
    $previous = config('database.connections.primary');
    $this->actingAs($this->operator, 'central')->get($this->url)->assertOk()
        ->assertSee($this->tenantAdmin->email)->assertDontSee($reader->email)->assertDontSee($this->tenantAdmin->password);
    expect(config('database.connections.primary'))->toBe($previous)->and(tenant())->toBeNull();
});

it('updates admin contact information and logs the central operator', function () {
    Log::spy();
    $password = $this->tenantAdmin->password;
    $this->actingAs($this->operator, 'central')->put($this->url.'/'.$this->tenantAdmin->id, [
        'name' => 'Recovered Owner', 'email' => 'recovered@acme.test',
    ])->assertRedirect($this->url);
    expect($this->tenantAdmin->fresh()->name)->toBe('Recovered Owner')->and($this->tenantAdmin->fresh()->password)->toBe($password);
    Log::shouldHaveReceived('notice')->once()->withArgs(fn ($message, $context) => $context['central_operator_id'] === $this->operator->id && $context['password_changed'] === false);
});

it('hashes reset passwords rotates remember tokens and revokes only that tenants sessions', function () {
    $other = create_tenant_with_domain('globex.localhost');
    create_tenant_session('acme-session', $this->tenant);
    create_tenant_session('globex-session', $other);
    $this->tenantAdmin->forceFill(['remember_token' => 'old-token'])->save();
    $this->actingAs($this->operator, 'central')->put($this->url.'/'.$this->tenantAdmin->id, [
        'name' => $this->tenantAdmin->name, 'email' => $this->tenantAdmin->email,
        'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
    ])->assertRedirect($this->url);
    $admin = $this->tenantAdmin->fresh();
    expect(Hash::check('new-password-123', $admin->password))->toBeTrue()->and($admin->remember_token)->not->toBe('old-token')
        ->and(app(TenantSessionManager::class)->countFor($this->tenant))->toBe(0)
        ->and(app(TenantSessionManager::class)->countFor($other))->toBe(1);
});

it('rejects duplicate email weak passwords and non-admin targets', function () {
    $reader = create_tenant_user('reader@acme.test');
    $previous = config('database.connections.primary');
    $this->actingAs($this->operator, 'central')->put($this->url.'/'.$this->tenantAdmin->id, [
        'name' => 'Owner', 'email' => $reader->email,
    ])->assertSessionHasErrors('email');
    expect(config('database.connections.primary'))->toBe($previous);
    $this->put($this->url.'/'.$this->tenantAdmin->id, [
        'name' => 'Owner', 'email' => $this->tenantAdmin->email, 'password' => 'short', 'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');
    $this->put($this->url.'/'.$reader->id, ['name' => 'Owner', 'email' => 'other@acme.test'])->assertNotFound();
    $this->put($this->url.'/01ARZ3NDEKTSV4RRFFQ69G5FAV', ['name' => 'Owner', 'email' => 'other@acme.test'])->assertNotFound();
});

it('requires central authentication and rejects tenant host access', function () {
    $this->get($this->url)->assertRedirect('/login');
    $this->actingAs($this->tenantAdmin, 'tenant')->put($this->url.'/'.$this->tenantAdmin->id, [
        'name' => 'No', 'email' => 'no@acme.test',
    ])->assertRedirect('/login');
    $this->get('http://acme.localhost/tenants/'.$this->tenant->id.'/admins')->assertNotFound();
});

it('cannot update an administrator from a different tenant', function () {
    $other = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($other);
    $this->seed(RbacSeeder::class);
    $foreignAdmin = create_tenant_user('owner@globex.test');
    $foreignAdmin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app(App\Services\Database\TenantConnectionManager::class)->initializeTenant($this->tenant);

    $this->actingAs($this->operator, 'central')->put($this->url.'/'.$foreignAdmin->id, [
        'name' => 'Wrong tenant', 'email' => 'wrong@example.test',
    ])->assertNotFound();
    app(App\Services\Database\TenantConnectionManager::class)->initializeTenant($other);
    expect($foreignAdmin->fresh()->email)->toBe('owner@globex.test');
});
