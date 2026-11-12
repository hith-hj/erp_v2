<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| FeatureChecker — is this tenant entitled to that capability?
|--------------------------------------------------------------------------
|
| A feature is answered by the *resolved* plan, so a template declaration, a
| negotiated opt-out and a temporary extension all count. Each test pins one of
| those sources, plus the fail-closed cases a gate must get right.
|
*/

use App\Enums\ExtensionKind;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use App\Services\Plans\FeatureChecker;
use App\Services\Plans\PlanResolver;
use Tests\TestCase;

uses(TestCase::class);

/**
 * A tenant bound to a template granting the given features.
 *
 * @param  array<int, string>  $features
 */
function checked_tenant(array $features = []): Tenant
{
    $plan = Plan::factory()->create([
        'features_json' => array_fill_keys($features, ['enabled' => true]),
    ]);

    return tenant_bound_to($plan);
}

/**
 * A tenant subscribed to the given template.
 */
function tenant_bound_to(Plan $plan): Tenant
{
    $tenant = Tenant::factory()->create();
    TenantSubscription::factory()->onPlan($plan)->forTenant($tenant)->create();

    return $tenant->fresh();
}

function check_feature(?Tenant $tenant, string $feature): bool
{
    return app(FeatureChecker::class)->allows($tenant, $feature);
}

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('grants a feature the template declares', function () {
    expect(check_feature(checked_tenant(['reporting.export']), 'reporting.export'))->toBeTrue();
});

it('denies a feature the template never mentions', function () {
    expect(check_feature(checked_tenant(['reporting.export']), 'api.access'))->toBeFalse();
});

it('denies a feature the template explicitly disables', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => false]],
    ]);

    expect(check_feature(tenant_bound_to($plan), 'reporting.export'))->toBeFalse();
});

it('honours an inherited feature', function () {
    $parent = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);
    $child = Plan::factory()->inheriting($parent)->create();

    expect(check_feature(tenant_bound_to($child), 'reporting.export'))->toBeTrue();
});

it('honours a subscription opt-out over the template', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);
    $tenant = Tenant::factory()->create();

    TenantSubscription::factory()
        ->onPlan($plan)
        ->forTenant($tenant)
        ->withFeatures(['reporting.export' => false])
        ->create();

    expect(check_feature($tenant->fresh(), 'reporting.export'))->toBeFalse();
});

it('honours a subscription opt-in the template stays silent about', function () {
    $plan = Plan::factory()->create(['features_json' => []]);
    $tenant = Tenant::factory()->create();

    TenantSubscription::factory()
        ->onPlan($plan)
        ->forTenant($tenant)
        ->withFeatures(['api.access' => true])
        ->create();

    expect(check_feature($tenant->fresh(), 'api.access'))->toBeTrue();
});

it('honours a live feature extension', function () {
    $tenant = checked_tenant();
    $subscription = $tenant->currentSubscription();

    SubscriptionExtension::factory()->forSubscription($subscription)->create([
        'kind' => ExtensionKind::FEATURE,
        'feature_key' => 'reporting.export',
    ]);

    expect(check_feature($tenant, 'reporting.export'))->toBeTrue();
});

it('ignores an expired feature extension', function () {
    $tenant = checked_tenant();
    $subscription = $tenant->currentSubscription();

    SubscriptionExtension::factory()->forSubscription($subscription)->create([
        'kind' => ExtensionKind::FEATURE,
        'feature_key' => 'reporting.export',
        'ends_at' => now()->subDay(),
    ]);

    expect(check_feature($tenant, 'reporting.export'))->toBeFalse();
});

it('denies every feature when there is no tenant in context', function () {
    expect(check_feature(null, 'reporting.export'))->toBeFalse();
});

it('denies a feature to an unsubscribed tenant', function () {
    expect(check_feature(Tenant::factory()->create(), 'reporting.export'))->toBeFalse();
});

it('still reports entitlement for a tenant whose term has ended', function () {
    $tenant = checked_tenant(['reporting.export']);

    $tenant->currentSubscription()->update(['ends_at' => now()->subDay()]);

    // Entitlement and writability are deliberately separate: expiry makes the
    // tenant read-only, it does not un-grant the features it paid for.
    expect(check_feature($tenant, 'reporting.export'))->toBeTrue()
        ->and(app(PlanResolver::class)->resolve($tenant)->allowsWrite())->toBeFalse();
});

it('requires every listed feature for allowsAll', function () {
    $tenant = checked_tenant(['reporting.export']);

    expect(app(FeatureChecker::class)->allowsAll($tenant, 'reporting.export'))->toBeTrue()
        ->and(app(FeatureChecker::class)->allowsAll($tenant, 'reporting.export', 'api.access'))->toBeFalse()
        // A gate that names no feature is a mistake, never a free pass.
        ->and(app(FeatureChecker::class)->allowsAll($tenant))->toBeFalse();
});
