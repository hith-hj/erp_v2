<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PlanResolver — the four layers folded into one entitlement
|--------------------------------------------------------------------------
|
| The layering order is the whole contract: a template's limit is only a
| default, an override is what the customer negotiated, and an extension is
| what was granted on top. Each test pins one boundary between those.
|
*/

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use App\Services\Plans\PlanResolver;
use App\Services\Plans\SubscriptionManager;
use Tests\TestCase;

uses(TestCase::class);

/**
 * A tenant subscribed to a plan built from the given limits and features.
 *
 * @param  array<string, int|float>  $limits
 * @param  array<int, string>  $features
 */
function tenant_on(
    array $limits = [],
    array $features = [],
    ?Plan $plan = null,
): array {
    $plan ??= Plan::factory()->create([
        'limits_json' => $limits,
        'features_json' => array_fill_keys($features, ['enabled' => true]),
    ]);

    $tenant = Tenant::factory()->create();
    $subscription = TenantSubscription::factory()->onPlan($plan)->forTenant($tenant)->create();

    return [$tenant->fresh(), $subscription, $plan];
}

/**
 * Attach a live limit extension to a subscription.
 */
function give_limit(TenantSubscription $subscription, int $delta): SubscriptionExtension
{
    return SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->create([
            'kind' => ExtensionKind::LIMIT,
            'limit_key' => PlanLimit::MAX_OPERATIONAL_DATABASES->value,
            'limit_delta' => $delta,
        ]);
}

/**
 * Resolve a tenant's effective plan.
 *
 * Not named `resolve()`: Laravel's container already defines that global
 * helper, and redeclaring it is a fatal error.
 */
function effective_for(Tenant $tenant)
{
    return app(PlanResolver::class)->resolve($tenant);
}

// ── Nothing bound ───────────────────────────────────────────────────────────

it('resolves nothing for an unsubscribed tenant', function () {
    $effective = effective_for(Tenant::factory()->create());

    expect($effective->isSubscribed())->toBeFalse()
        ->and($effective->limits())->toBe([])
        ->and($effective->features())->toBe([])
        // Denied, not unlimited: an unsubscribed tenant may not write.
        ->and($effective->allowsWrite())->toBeFalse()
        ->and($effective->grants('anything'))->toBeFalse();
});

it('treats a subscription bound to a missing plan as unsubscribed', function () {
    $plan = Plan::factory()->create();
    $tenant = Tenant::factory()->create();
    $subscription = TenantSubscription::factory()->onPlan($plan)->forTenant($tenant)->create();

    $plan->delete();

    $effective = effective_for($tenant->fresh());

    // Never silently unlimited: a dangling plan fails closed.
    expect($effective->isSubscribed())->toBeFalse()
        ->and($effective->allowsWrite())->toBeFalse();
});

// ── Layer 1: the template ────────────────────────────────────────────────────

it('resolves the template limits when nothing overrides them', function () {
    [$tenant] = tenant_on([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5,
        PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 500,
    ]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(5)
        ->and(effective_for($tenant)->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB))->toBe(500);
});

it('reports an undeclared limit as unbounded rather than zero', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);

    // Null means "nothing caps this", which is the opposite of 0.
    expect(effective_for($tenant)->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB))->toBeNull();
});

// ── Layer 2: overrides ──────────────────────────────────────────────────────

it('lets an override replace the template limit', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    $subscription->update(['overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 50]]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(50);
});

it('inherits a limit the override does not mention', function () {
    [$tenant, $subscription] = tenant_on([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
        PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 500,
    ]);

    $subscription->update(['overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 50]]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(50)
        ->and(effective_for($tenant)->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB))->toBe(500);
});

it('applies a template inheritance chain before the override', function () {
    $parent = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 10,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 900,
        ],
    ]);

    $child = Plan::factory()->inheriting($parent)->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3],
    ]);

    $tenant = Tenant::factory()->create();
    $subscription = TenantSubscription::factory()->onPlan($child)->forTenant($tenant)->create([
        'overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7],
    ]);

    $effective = effective_for($tenant);

    // Child's own 3 wins over the parent's 10, then the override wins over both.
    expect($effective->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(7)
        // Inherited from the parent, untouched by the child and the override.
        ->and($effective->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB))->toBe(900);
});
// ── Layer 3: extensions ─────────────────────────────────────────────────────

it('adds a live limit extension on top of the resolved limit', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    give_limit($subscription, 3);

    // Additive, unlike an override: 2 + 3, not 3.
    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(5);
});

it('adds an extension on top of an override', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    $subscription->update(['overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 50]]);
    give_limit($subscription, 3);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(53);
});

it('ignores an extension that has already expired', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    give_limit($subscription, 3);
    $subscription->extensions()->update(['ends_at' => now()->subDay()]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);
});

it('ignores an extension that has not started yet', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    give_limit($subscription, 3);
    $subscription->extensions()->update(['starts_at' => now()->addWeek()]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);
});

it('sums several live extensions', function () {
    [$tenant, $subscription] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    give_limit($subscription, 1);
    give_limit($subscription, 4);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(7);
});

// ── Features ────────────────────────────────────────────────────────────────

it('resolves the features the template grants', function () {
    [$tenant] = tenant_on([], ['reporting.export']);

    expect(effective_for($tenant)->grants('reporting.export'))->toBeTrue()
        ->and(effective_for($tenant)->grants('billing.invoices'))->toBeFalse();
});

it('lets a feature override opt a tenant out of a template feature', function () {
    [$tenant, $subscription] = tenant_on([], ['reporting.export']);

    $subscription->update(['feature_overrides_json' => ['reporting.export' => false]]);

    expect(effective_for($tenant)->grants('reporting.export'))->toBeFalse();
});

it('lets a feature override opt a tenant into a feature no template grants', function () {
    [$tenant, $subscription] = tenant_on([], []);

    $subscription->update(['feature_overrides_json' => ['reporting.export' => true]]);

    expect(effective_for($tenant)->grants('reporting.export'))->toBeTrue();
});

it('grants a feature through an extension without moving the tenant', function () {
    [$tenant, $subscription] = tenant_on([], []);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->create(['kind' => ExtensionKind::FEATURE, 'feature_key' => 'reporting.export']);

    expect(effective_for($tenant)->grants('reporting.export'))->toBeTrue()
        ->and($tenant->fresh()->subscriptions()->count())->toBe(1);
});

it('does not let an expired feature extension keep granting', function () {
    [$tenant, $subscription] = tenant_on([], []);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->create([
            'kind' => ExtensionKind::FEATURE,
            'feature_key' => 'reporting.export',
            'ends_at' => now()->subDay(),
        ]);

    expect(effective_for($tenant)->grants('reporting.export'))->toBeFalse();
});

it('inherits a feature down a template chain', function () {
    $parent = Plan::factory()->granting(['reporting.export'])->create();
    $child = Plan::factory()->inheriting($parent)->create();

    $tenant = Tenant::factory()->create();
    TenantSubscription::factory()->onPlan($child)->forTenant($tenant)->create();

    expect(effective_for($tenant)->grants('reporting.export'))->toBeTrue();
});

// ── Layer 4: the term ───────────────────────────────────────────────────────

it('allows writes on a perpetual subscription', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);
    $tenant->currentSubscription()->update(['ends_at' => null]);

    $effective = effective_for($tenant);

    expect($effective->isExpired())->toBeFalse()
        ->and($effective->expiresAt())->toBeNull()
        ->and($effective->allowsWrite())->toBeTrue();
});

it('refuses writes once the term has ended', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);
    $tenant->currentSubscription()->update([
        'ends_at' => now()->subDay(),
        'grace_ends_at' => null,
    ]);

    $effective = effective_for($tenant);

    expect($effective->isExpired())->toBeTrue()
        ->and($effective->allowsWrite())->toBeFalse();
});

it('keeps a tenant writable inside its grace window', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);
    $tenant->currentSubscription()->update([
        'ends_at' => now()->subDay(),
        'grace_ends_at' => now()->addDays(5),
    ]);

    $effective = effective_for($tenant);

    expect($effective->isExpired())->toBeTrue()
        ->and($effective->isInGrace())->toBeTrue()
        ->and($effective->allowsWrite())->toBeTrue();
});

it('closes the door once the grace window has also passed', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);
    $tenant->currentSubscription()->update([
        'ends_at' => now()->subDays(10),
        'grace_ends_at' => now()->subDay(),
    ]);

    expect(effective_for($tenant)->isInGrace())->toBeFalse()
        ->and(effective_for($tenant)->allowsWrite())->toBeFalse();
});

it('honours a live time extension when deciding expiry', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);
    $subscription = $tenant->currentSubscription();
    $subscription->update(['ends_at' => now()->subDay()]);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->create([
            'kind' => ExtensionKind::TIME,
            'extra_days' => 30,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);

    expect(effective_for($tenant)->isExpired())->toBeFalse()
        ->and(effective_for($tenant)->allowsWrite())->toBeTrue();
});

// ── Memoisation ─────────────────────────────────────────────────────────────

it('returns the same resolved plan twice within a request', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5]);

    expect(effective_for($tenant))->toBe(effective_for($tenant));
});

it('re-resolves after a subscription write forgets the memo', function () {
    [$tenant] = tenant_on([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(2);

    app(SubscriptionManager::class)->changePlan(
        $tenant,
        Plan::factory()->create([
            'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 9],
        ])
    );

    expect(effective_for($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(9);
});
