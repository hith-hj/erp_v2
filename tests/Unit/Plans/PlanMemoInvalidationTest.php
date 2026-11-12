<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Plan memo invalidation — the invariant, enforced on the row itself
|--------------------------------------------------------------------------
|
| The resolver memoises a tenant's effective plan for the request, and
| SubscriptionManager forgets it on every write. That is a convention, not a
| guarantee: a direct model write bypasses the manager entirely. These tests
| deliberately take the bypassing path and assert the memo is still correct
| afterwards — a stale entitlement is a billing incident, not a cosmetic bug.
|
*/

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use App\Services\Plans\PlanResolver;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Resolve through the shared request-scoped resolver, so the memo is exercised.
 */
function memo_plan_for(Tenant $tenant)
{
    return app(PlanResolver::class)->resolve($tenant);
}

/**
 * A tenant bound to a template carrying the given limits.
 *
 * @param  array<string, int|float>  $limits
 * @return array{0: Tenant, 1: TenantSubscription, 2: Plan}
 */
function memo_subscribed_tenant(array $limits = []): array
{
    $plan = Plan::factory()->create(['limits_json' => $limits]);
    $tenant = Tenant::factory()->create();
    $subscription = TenantSubscription::factory()->onPlan($plan)->forTenant($tenant)->create();

    return [$tenant->fresh(), $subscription, $plan];
}

// ── The subscription row ─────────────────────────────────────────────────────

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('re-resolves after the subscription is updated outside the manager', function () {
    [$tenant, $subscription] = memo_subscribed_tenant([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
    ]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);

    // No SubscriptionManager in sight: this is exactly the write its own
    // forget() cannot cover.
    $subscription->update([
        'overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7],
    ]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(7);
});

it('re-resolves to unsubscribed after the subscription is deleted directly', function () {
    [$tenant, $subscription] = memo_subscribed_tenant([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
    ]);

    expect(memo_plan_for($tenant)->isSubscribed())->toBeTrue();

    $subscription->delete();

    expect(memo_plan_for($tenant)->isSubscribed())->toBeFalse()
        ->and(memo_plan_for($tenant)->allowsWrite())->toBeFalse();
});

// ── The extension row ────────────────────────────────────────────────────────

it('re-resolves after a limit extension is created outside the manager', function () {
    [$tenant, $subscription] = memo_subscribed_tenant([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
    ]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);

    SubscriptionExtension::factory()->forSubscription($subscription)->create([
        'kind' => ExtensionKind::LIMIT,
        'limit_key' => PlanLimit::MAX_OPERATIONAL_DATABASES->value,
        'limit_delta' => 3,
    ]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(5);
});

it('re-resolves after a feature extension is created outside the manager', function () {
    [$tenant, $subscription] = memo_subscribed_tenant();

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeFalse();

    SubscriptionExtension::factory()->forSubscription($subscription)->create([
        'kind' => ExtensionKind::FEATURE,
        'feature_key' => 'reporting.export',
    ]);

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeTrue();
});

it('re-resolves after an extension is deleted directly', function () {
    [$tenant, $subscription] = memo_subscribed_tenant();

    $extension = SubscriptionExtension::factory()->forSubscription($subscription)->create([
        'kind' => ExtensionKind::FEATURE,
        'feature_key' => 'reporting.export',
    ]);

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeTrue();

    $extension->delete();

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeFalse();
});

// ── The template itself ──────────────────────────────────────────────────────

it('re-resolves every bound tenant after the template is edited', function () {
    [$tenant, , $plan] = memo_subscribed_tenant([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
    ]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);

    // A template edit reprices every tenant on it (and on its descendants), so
    // the whole memo has to go rather than one tenant's entry.
    $plan->update(['limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 11]]);

    expect(memo_plan_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(11);
});

it('re-resolves after the template gains a feature', function () {
    [$tenant, , $plan] = memo_subscribed_tenant();

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeFalse();

    $plan->update(['features_json' => ['reporting.export' => ['enabled' => true]]]);

    expect(memo_plan_for($tenant)->grants('reporting.export'))->toBeTrue();
});
