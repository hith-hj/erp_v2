<?php

declare(strict_types=1);

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
});

it('keeps the catalogue closed to guests', function () {
    $this->get($this->baseUrl.'/features')->assertRedirect();
});

it('lists only code registered capabilities without editing controls', function () {
    config(['features' => ['test.export' => ['name' => 'Export test data', 'description' => 'Test capability']]]);
    $this->actingAs($this->admin, 'central')->get($this->baseUrl.'/features')
        ->assertOk()->assertSee('test.export')->assertSee('Export test data')->assertDontSee('New feature');
});

it('shows an empty catalogue when no capabilities are implemented', function () {
    config(['features' => []]);
    $this->actingAs($this->admin, 'central')->get($this->baseUrl.'/features')
        ->assertOk()->assertSee('No features are defined yet');
});

it('does not expose feature mutation endpoints', function () {
    $this->actingAs($this->admin, 'central');
    $this->post($this->baseUrl.'/features', ['key' => 'made.up'])->assertStatus(405);
    $this->get($this->baseUrl.'/features/create')->assertNotFound();
    $this->put($this->baseUrl.'/features/example')->assertNotFound();
    $this->delete($this->baseUrl.'/features/example')->assertNotFound();
});

it('denies an unregistered feature even when stored as granted', function () {
    $plan = new App\Domain\Plans\EffectivePlan(
        plan: null, subscription: null, limits: [], features: ['made.up' => true], expiresAt: null, graceEndsAt: null, allowsWrite: true,
    );
    expect($plan->grants('made.up'))->toBeFalse();
});

it('rejects unknown grants submitted through plans and subscriptions', function () {
    $this->actingAs($this->admin, 'central');
    $this->post($this->baseUrl.'/plans', [
        'name' => 'Forged', 'slug' => 'forged', 'features' => ['made.up' => '1'],
    ])->assertSessionHasErrors('features');
    $tenant = App\Models\Central\Tenant::factory()->create();
    $this->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-feature', [
        'feature_key' => 'made.up',
    ])->assertSessionHasErrors('feature_key');
});

it('rejects unregistered keys in programmatic subscription writes', function () {
    $tenant = App\Models\Central\Tenant::factory()->create();
    $manager = app(App\Services\Plans\SubscriptionManager::class);
    expect(fn () => $manager->extendFeature($tenant, 'made.up'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $manager->assign($tenant, App\Models\Central\Plan::factory()->create(), featureOverrides: ['made.up' => true]))
        ->toThrow(InvalidArgumentException::class);
});
