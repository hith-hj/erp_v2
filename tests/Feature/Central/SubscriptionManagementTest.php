<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Central subscription management (Spec §35)
|--------------------------------------------------------------------------
|
| Every write on this screen goes through SubscriptionManager, so what these
| tests really pin is that the *screen* cannot bypass it: a binding stays
| single, a superseded row survives as history, an extension moves the
| effective limit without rebinding the tenant, and a cancellation leaves the
| tenant readable rather than deleting anything.
|
*/

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Plans\FeatureChecker;

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);

    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();

    $this->plan = Plan::factory()->create([
        'name' => 'Enterprise',
        'slug' => 'enterprise',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2],
    ]);
});

it('keeps the screen closed to guests', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->get($this->baseUrl.'/tenants/'.$tenant->id.'/subscription')->assertRedirect();
});

it('binds a plan to a tenant that had none', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $this->plan->id])
        ->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id.'/subscription');

    $subscription = $tenant->fresh()->currentSubscription();

    expect($subscription)->not->toBeNull()
        ->and($subscription->plan_id)->toBe($this->plan->id)
        ->and($subscription->status->value)->toBe('active');
});

it('supersedes the previous row on a re-bind, keeping it as history', function () {
    $tenant = Tenant::factory()->subscribed($this->plan)->create();
    $first = $tenant->currentSubscription();

    $other = Plan::factory()->create(['slug' => 'starter', 'name' => 'Starter']);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $other->id]);

    $tenant = $tenant->fresh();

    expect($tenant->subscriptions()->count())->toBe(2)
        ->and($tenant->subscriptions()->current()->count())->toBe(1)
        ->and($tenant->currentSubscription()->plan_id)->toBe($other->id)
        ->and($tenant->currentSubscription()->supersedes_id)->toBe($first->id)
        ->and($first->fresh()->status->value)->toBe('superseded');
});

it('applies a negotiated limit override to the effective plan only', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', [
            'plan_id' => $this->plan->id,
            'limits' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 25],
        ]);

    $subscription = $tenant->fresh()->currentSubscription();

    expect($subscription->overrides_json)->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 25])
        ->and(app(App\Services\Plans\PlanResolver::class)->resolve($subscription->tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(25)
        // One tenant's negotiation must not reprice the template for everyone.
        ->and($this->plan->fresh()->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);
});

it('shows the template against the effective limit', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', [
            'plan_id' => $this->plan->id,
            'limits' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 25],
        ]);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/tenants/'.$tenant->id.'/subscription')
        ->assertOk()
        ->assertSee('Enterprise')
        ->assertSee('Effective entitlements')
        ->assertSee('Override');
});

it('extends the term without rebinding the tenant', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', [
            'plan_id' => $this->plan->id,
            'ends_at' => now()->addDays(10)->toDateString(),
        ]);

    $before = $tenant->fresh()->currentSubscription()->effectiveEnd();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-time', [
            'extra_days' => 30,
            'reason' => 'Goodwill',
        ]);

    $tenant = $tenant->fresh();
    $subscription = $tenant->currentSubscription();

    // The same binding...
    expect($subscription->plan_id)->toBe($this->plan->id)
        ->and($tenant->subscriptions()->count())->toBe(1)
        // ...a longer term, and the reason recorded for the audit trail.
        ->and($subscription->effectiveEnd()->greaterThan($before))->toBeTrue()
        ->and($subscription->extensions()->count())->toBe(1)
        ->and($subscription->extensions()->first()->reason)->toBe('Goodwill');
});

it('grants a feature on top of the plan', function () {

    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $this->plan->id]);

    expect(app(FeatureChecker::class)->allows($tenant->fresh(), 'reporting.export'))->toBeFalse();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-feature', [
            'feature_key' => 'reporting.export',
        ]);

    expect(app(FeatureChecker::class)->allows($tenant->fresh(), 'reporting.export'))->toBeTrue();
});

it('raises a limit additively rather than replacing it', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $this->plan->id]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-limit', [
            'limit_key' => PlanLimit::MAX_OPERATIONAL_DATABASES->value,
            'delta' => 3,
        ]);

    $tenant = $tenant->fresh();

    expect(app(App\Services\Plans\PlanResolver::class)->resolve($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))
        ->toBe(5)
        // Additive: the template is still what it was.
        ->and($this->plan->fresh()->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);
});

it('refuses a feature key that is not in the catalogue', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $this->plan->id]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-feature', [
            'feature_key' => 'typo.export',
        ])
        ->assertSessionHasErrors('feature_key');
});

it('refuses a negative limit delta', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription', ['plan_id' => $this->plan->id]);

    // Lowering a limit is a renegotiation, which is what an override is for —
    // an additive extension must not be able to take a cap below the usage it
    // is compared against.
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-limit', [
            'limit_key' => PlanLimit::MAX_OPERATIONAL_DATABASES->value,
            'delta' => -5,
        ])
        ->assertSessionHasErrors('delta');
});

it('cancels without deleting anything, leaving the tenant read-only', function () {
    $tenant = Tenant::factory()->subscribed($this->plan)->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/cancel')
        ->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id.'/subscription');

    $tenant = $tenant->fresh();
    $row = $tenant->subscriptions()->firstOrFail();

    expect($row->status->value)->toBe('cancelled')
        ->and($row->allowsWrite())->toBeFalse()
        // History is kept, and a cancelled row no longer binds the tenant.
        ->and($tenant->subscriptions()->count())->toBe(1)
        ->and($tenant->currentSubscription())->toBeNull();
});

it('explains rather than crashes when there is nothing to extend', function () {
    $tenant = Tenant::factory()->unsubscribed()->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/subscription/extend-time', ['extra_days' => 30])
        ->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id.'/subscription')
        ->assertSessionHas('error');
});
