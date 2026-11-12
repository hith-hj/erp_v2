<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SubscriptionManager — the single writer of subscription state
|--------------------------------------------------------------------------
|
| The invariants asserted here are the ones that would otherwise rot silently:
| a tenant bound to two plans, or a `tenants.plan` pointer that disagrees with
| the subscription it claims to mirror.
|
*/

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Exceptions\PlanException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use App\Services\Plans\SubscriptionManager;
use Tests\TestCase;

uses(TestCase::class);

/**
 * A tenant already bound to a fresh plan, via the manager itself.
 */
function subscribed_tenant(?Plan $plan = null): array
{
    $plan ??= Plan::factory()->create();
    $tenant = Tenant::factory()->create();

    $subscription = app(SubscriptionManager::class)->assign($tenant, $plan);

    return [$tenant->fresh(), $plan, $subscription];
}

// ── assign() ────────────────────────────────────────────────────────────────

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('binds a tenant to a plan and keeps the tenant plan pointer in step', function () {
    [$tenant, $plan, $subscription] = subscribed_tenant();

    expect($subscription->plan_id)->toBe($plan->id)
        ->and($tenant->currentPlan()?->id)->toBe($plan->id)
        ->and($tenant->currentSubscription()?->id)->toBe($subscription->id);
});

it('supersedes the previous subscription rather than binding two at once', function () {
    [$tenant] = subscribed_tenant();
    $first = $tenant->currentSubscription();

    $second = app(SubscriptionManager::class)->assign($tenant, Plan::factory()->create());

    expect($tenant->subscriptions()->current()->count())->toBe(1)
        ->and($tenant->currentSubscription()?->id)->toBe($second->id)
        ->and($first->fresh()->status)->toBe(SubscriptionStatus::SUPERSEDED)
        ->and($second->supersedes_id)->toBe($first->id);
});

it('records a perpetual subscription when no end date is given', function () {
    [, , $subscription] = subscribed_tenant();

    expect($subscription->ends_at)->toBeNull()
        ->and($subscription->effectiveEnd())->toBeNull();
});

it('stores per-tenant overrides without touching the template', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2],
    ]);

    $tenant = Tenant::factory()->create();

    app(SubscriptionManager::class)->assign(
        $tenant,
        $plan,
        overrides: [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 50],
    );

    expect($tenant->fresh()->currentSubscription()?->overrides_json)->toBe([
        PlanLimit::MAX_OPERATIONAL_DATABASES->value => 50,
    ])
        ->and($plan->fresh()->limits_json)->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2]);
});

it('refuses an override naming a limit that does not exist', function () {
    // Otherwise the typo silently overrides a limit nothing checks, and the
    // tenant is quietly granted unlimited headroom.
    $tenant = Tenant::factory()->create();

    expect(fn () => app(SubscriptionManager::class)->assign(
        $tenant,
        Plan::factory()->create(),
        overrides: ['max_warp_drives' => 99],
    ))->toThrow(InvalidArgumentException::class, 'max_warp_drives');
});

it('writes no subscription when an override is rejected', function () {
    $tenant = Tenant::factory()->create();

    try {
        app(SubscriptionManager::class)->assign(
            $tenant,
            Plan::factory()->create(),
            overrides: ['max_warp_drives' => 99],
        );
    } catch (InvalidArgumentException) {
        // Expected.
    }

    expect($tenant->subscriptions()->count())->toBe(0);
});
// ── changePlan() ────────────────────────────────────────────────────────────

it('moves a tenant to another plan and repoints the tenant plan', function () {
    [$tenant, , $original] = subscribed_tenant();

    $target = Plan::factory()->create();
    $moved = app(SubscriptionManager::class)->changePlan($tenant, $target);

    expect($moved->plan_id)->toBe($target->id)
        ->and($tenant->fresh()->currentPlan()?->id)->toBe($target->id)
        ->and($original->fresh()->status)->toBe(SubscriptionStatus::SUPERSEDED);
});

it('carries negotiated overrides across a plan change', function () {
    $tenant = Tenant::factory()->create();

    app(SubscriptionManager::class)->assign(
        $tenant,
        Plan::factory()->create(),
        overrides: [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 42],
    );

    $moved = app(SubscriptionManager::class)->changePlan($tenant->fresh(), Plan::factory()->create());

    // Overrides describe the customer, not the plan they were on.
    expect($moved->overrides_json)->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 42]);
});

it('never extends a paid term just because the plan changed', function () {
    $tenant = Tenant::factory()->create();

    app(SubscriptionManager::class)->assign(
        $tenant,
        Plan::factory()->create(),
        endsAt: now()->addMonths(6),
    );

    $moved = app(SubscriptionManager::class)->changePlan($tenant->fresh(), Plan::factory()->create());

    expect($moved->ends_at->greaterThan(now()->addMonths(5)))->toBeTrue()
        ->and($moved->ends_at->lessThan(now()->addMonths(7)))->toBeTrue();
});

// ── extensions ──────────────────────────────────────────────────────────────

it('extends the term with a time extension', function () {
    [$tenant] = subscribed_tenant();

    $extension = app(SubscriptionManager::class)->extendTime($tenant, 30, reason: 'goodwill');

    expect($extension->kind)->toBe(ExtensionKind::TIME)
        ->and($extension->extra_days)->toBe(30)
        ->and($extension->reason)->toBe('goodwill');
});

it('grants a feature without rebinding the tenant to another plan', function () {
    [$tenant, $plan] = subscribed_tenant();

    $extension = app(SubscriptionManager::class)->extendFeature($tenant, 'reporting.export');

    expect($extension->feature_key)->toBe('reporting.export')
        ->and($extension->kind)->toBe(ExtensionKind::FEATURE)
        // The whole point of an extension: the tenant stays on its plan.
        ->and($tenant->fresh()->currentPlan()?->id)->toBe($plan->id)
        ->and($tenant->fresh()->subscriptions()->count())->toBe(1);
});

it('applies a dated time extension to the effective end', function () {
    $tenant = Tenant::factory()->create();

    app(SubscriptionManager::class)->assign(
        $tenant,
        Plan::factory()->create(),
        endsAt: now()->addDays(5),
    );

    app(SubscriptionManager::class)->extendTime(
        $tenant->fresh(),
        30,
        endsAt: now()->addDays(35),
    );

    expect($tenant->fresh()->currentSubscription()->effectiveEnd()
        ->greaterThan(now()->addDays(30)))->toBeTrue();
});

it('makes the term perpetual when a time extension has no end date', function () {
    $tenant = Tenant::factory()->create();

    app(SubscriptionManager::class)->assign(
        $tenant,
        Plan::factory()->create(),
        endsAt: now()->addDays(5),
    );

    // An open-ended grant is perpetual, so the tenant is no longer on a clock.
    app(SubscriptionManager::class)->extendTime($tenant->fresh(), 30);

    expect($tenant->fresh()->currentSubscription()->effectiveEnd())->toBeNull();
});

it('refuses a limit extension naming a limit that does not exist', function () {
    [$tenant] = subscribed_tenant();

    expect(fn () => app(SubscriptionManager::class)->extendLimit($tenant, 'max_warp_drives', 5))
        ->toThrow(InvalidArgumentException::class, 'max_warp_drives');
});

it('refuses to extend a tenant that has no subscription', function () {
    // A tenant can legitimately be unsubscribed, but extending nothing is a
    // mistake worth failing loudly on rather than writing an orphan row.
    $tenant = Tenant::factory()->create();

    expect(fn () => app(SubscriptionManager::class)->extendTime($tenant, 30))
        ->toThrow(PlanException::class, 'no active subscription');
});

it('writes no extension when the tenant has no subscription', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(SubscriptionManager::class)->extendTime($tenant, 30))
        ->toThrow(PlanException::class);

    expect(TenantSubscription::query()->count())->toBe(0);
});

// ── cancel() ────────────────────────────────────────────────────────────────

it('ends a subscription by choice but keeps the row as history', function () {
    [$tenant, , $subscription] = subscribed_tenant();

    $cancelled = app(SubscriptionManager::class)->cancel($tenant);

    expect($cancelled->status)->toBe(SubscriptionStatus::CANCELLED)
        ->and($cancelled->allowsWrite())->toBeFalse()
        // History is never deleted.
        ->and($subscription->fresh()->exists())->toBeTrue()
        ->and($tenant->fresh()->currentSubscription())->toBeNull();
});

it('refuses to cancel a tenant that has no subscription', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(SubscriptionManager::class)->cancel($tenant))
        ->toThrow(PlanException::class);
});
