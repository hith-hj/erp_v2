<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tenant subscriptions - time bounds and per-tenant overrides
|--------------------------------------------------------------------------
*/

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('treats a null end date as perpetual rather than as expired', function () {
    $subscription = TenantSubscription::factory()->create(['ends_at' => null]);

    expect($subscription->hasEnded())->toBeFalse()
        ->and($subscription->effectiveEnd())->toBeNull()
        ->and($subscription->allowsWrite())->toBeTrue();
});

it('reports a subscription past its end date as ended and read-only', function () {
    $subscription = TenantSubscription::factory()->expired()->create();

    expect($subscription->hasEnded())->toBeTrue()
        ->and($subscription->allowsWrite())->toBeFalse();
});

it('keeps a lapsed tenant inside its grace window writable', function () {
    $subscription = TenantSubscription::factory()->inGrace()->create();

    expect($subscription->hasEnded())->toBeTrue()
        ->and($subscription->isInGrace())->toBeTrue()
        ->and($subscription->allowsWrite())->toBeTrue();
});

it('is never in grace when there is no grace window', function () {
    $subscription = TenantSubscription::factory()->expired()->create(['grace_ends_at' => null]);

    expect($subscription->isInGrace())->toBeFalse();
});

it('counts only active and grace subscriptions as binding a tenant', function () {
    $tenant = Tenant::factory()->create();

    // Deliberately created oldest-last: the grace subscription is bound but
    // older, so "current" must be decided by recency, not by status priority.
    TenantSubscription::factory()->forTenant($tenant)->inGrace()->create();
    TenantSubscription::factory()->forTenant($tenant)->create(['status' => SubscriptionStatus::ACTIVE]);
    TenantSubscription::factory()->forTenant($tenant)->expired()->create();
    TenantSubscription::factory()->forTenant($tenant)->create(['status' => SubscriptionStatus::CANCELLED]);

    expect($tenant->subscriptions()->current()->count())->toBe(2)
        ->and($tenant->currentSubscription()?->status)->toBe(SubscriptionStatus::ACTIVE);
});

it('ignores a more recent expired subscription when picking the current one', function () {
    $tenant = Tenant::factory()->create();

    TenantSubscription::factory()->forTenant($tenant)->create(['status' => SubscriptionStatus::ACTIVE]);
    // Started later, so it would win a naive `latest()`, but it binds nothing.
    TenantSubscription::factory()->forTenant($tenant)->expired()->create();

    expect($tenant->currentSubscription()?->status)->toBe(SubscriptionStatus::ACTIVE);
});

it('returns null for a tenant that has never been subscribed', function () {
    // The dashboard must render a tenant before backfill has run.
    expect(Tenant::factory()->create()->currentSubscription())->toBeNull();
});

it('stores overrides separately from the template limits', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2],
    ]);

    $subscription = TenantSubscription::factory()->onPlan($plan)->create([
        'overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 25],
    ]);

    // The template is untouched: an override is the tenant's, not the
    // catalogue's.
    expect($subscription->fresh()->overrides_json)->toBe([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 25,
    ])
        ->and($plan->fresh()->limits_json)->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);
});
it('extends the term with a time extension', function () {
    $subscription = TenantSubscription::factory()->create([
        'ends_at' => now()->addDays(10),
    ]);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->time(30)
        ->expiresAt(now()->addDays(40))
        ->create();

    expect($subscription->fresh()->effectiveEnd()->greaterThan(now()->addDays(30)))->toBeTrue();
});

it('treats an open-ended time extension as perpetual', function () {
    $subscription = TenantSubscription::factory()->create(['ends_at' => now()->addDay()]);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->time(30)
        ->create();

    expect($subscription->fresh()->effectiveEnd())->toBeNull();
});

it('does not let a future perpetual extension make a subscription perpetual now', function () {
    // The extension never ends, but it has not started yet: honouring it now
    // would silently cancel a tenant's billing clock years early.
    $subscription = TenantSubscription::factory()->create(['ends_at' => now()->addDay()]);

    SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->time(30)
        ->startsAt(now()->addYear())
        ->create();

    expect($subscription->fresh()->effectiveEnd())->not->toBeNull()
        ->and($subscription->fresh()->hasEnded())->toBeFalse();
});

it('excludes an extension that has not started yet', function () {
    $subscription = TenantSubscription::factory()->create(['ends_at' => now()->addDay()]);

    $future = SubscriptionExtension::factory()
        ->forSubscription($subscription)
        ->time(30)
        ->startsAt(now()->addDays(5))
        ->expiresAt(now()->addDays(40))
        ->create();

    expect($subscription->fresh()->effectiveEnd()->greaterThan(now()->addDays(5)))->toBeFalse()
        ->and($future->isActiveAt())->toBeFalse();
});

it('includes an extension that has not expired yet', function () {
    $live = SubscriptionExtension::factory()
        ->startsAt(now()->subDay())
        ->expiresAt(now()->addDay())
        ->create();

    $expired = SubscriptionExtension::factory()
        ->startsAt(now()->subDays(5))
        ->expiresAt(now()->subDay())
        ->create();

    $active = SubscriptionExtension::query()->activeAt()->pluck('id');

    expect($active)->toContain($live->id)
        ->and($active)->not->toContain($expired->id);
});

it('grants a feature through an extension', function () {
    $extension = SubscriptionExtension::factory()->create([
        'kind' => ExtensionKind::FEATURE,
        'feature_key' => 'reporting.export',
    ]);

    expect($extension->grantsFeature())->toBeTrue();
});

it('does not treat a limit extension as a feature grant', function () {
    $extension = SubscriptionExtension::factory()->create([
        'kind' => ExtensionKind::LIMIT,
        'feature_key' => null,
        'limit_key' => PlanLimit::MAX_OPERATIONAL_DATABASES->value,
        'limit_delta' => 5,
    ]);

    expect($extension->grantsFeature())->toBeFalse();
});

it('keeps a chain of superseded subscriptions navigable', function () {
    $first = TenantSubscription::factory()->create();
    $second = TenantSubscription::factory()->create(['supersedes_id' => $first->id]);

    $first->update(['status' => SubscriptionStatus::SUPERSEDED]);

    expect($second->supersedes->id)->toBe($first->id)
        ->and($first->fresh()->supersededBy()->first()?->id)->toBe($second->id);
});
