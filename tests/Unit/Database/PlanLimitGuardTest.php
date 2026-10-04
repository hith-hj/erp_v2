<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PlanLimitGuard — the single authority on plan quota
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\PlanLimit;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\PlanLimitGuard;

uses(Tests\TestCase::class);

/**
 * A tenant whose plan allows `count` active operational databases.
 */
function tenant_with_plan(?int $count, int $sizeMb = 1000): Tenant
{
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => $count,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => $sizeMb,
        ],
    ]);

    return Tenant::factory()->subscribed($plan)->create();
}

function active_operational(Tenant $tenant, int $sizeMb = 0): TenantDatabase
{
    return TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => $sizeMb * 1_048_576,
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────
//  planFor()
// ─────────────────────────────────────────────────────────────────────────────

it('fails closed when the tenant has no subscription', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(PlanLimitGuard::class)->planFor($tenant))
        ->toThrow(TenantException::class, 'No plan assigned');
});

// ─────────────────────────────────────────────────────────────────────────────
//  assertCanProvision() — creation time: count AND size
// ─────────────────────────────────────────────────────────────────────────────

it('allows a new database while the plan has room', function () {
    $tenant = tenant_with_plan(2);
    active_operational($tenant, 5);

    expect(fn () => app(PlanLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks a new database when the plan count limit is reached', function () {
    $tenant = tenant_with_plan(1);
    active_operational($tenant);

    expect(fn () => app(PlanLimitGuard::class)->assertCanProvision($tenant))
        ->toThrow(PlanLimitExceededException::class, 'maximum 1 operational databases');
});

it('does not count non-active databases toward the plan count limit', function () {
    // A database abandoned mid-provisioning must not permanently consume the
    // tenant's allowance.
    $tenant = tenant_with_plan(2);
    active_operational($tenant);

    TenantDatabase::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    expect(app(PlanLimitGuard::class)->activeOperationalCount($tenant))->toBe(1)
        ->and(fn () => app(PlanLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('never counts primary databases toward the operational count limit', function () {
    $tenant = tenant_with_plan(1);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'status' => DatabaseStatus::ACTIVE,
    ]);

    expect(fn () => app(PlanLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks a new database when the total size limit is exceeded', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 11);

    expect(fn () => app(PlanLimitGuard::class)->assertCanProvision($tenant))
        ->toThrow(PlanLimitExceededException::class, 'exceeds the maximum of 10 MB');
});

it('accounts for the projected size of the database being created', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 5);

    $guard = app(PlanLimitGuard::class);

    expect(fn () => $guard->assertCanProvision($tenant, 4.0))
        ->not->toThrow(PlanLimitExceededException::class);

    expect(fn () => $guard->assertCanProvision($tenant, 6.0))
        ->toThrow(PlanLimitExceededException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
//  assertUsageWithinLimits() — runtime: size ONLY
// ─────────────────────────────────────────────────────────────────────────────

it('re-checks only the size limit at runtime, not the count limit', function () {
    // A tenant sitting exactly at its count cap is legitimate; rejecting it
    // here would lock the tenant out of the operational databases it already owns.
    $tenant = tenant_with_plan(1, 1000);
    active_operational($tenant, 5);

    expect(fn () => app(PlanLimitGuard::class)->assertUsageWithinLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('rejects runtime usage that has grown past the size limit', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 25);

    expect(fn () => app(PlanLimitGuard::class)->assertUsageWithinLimits($tenant))
        ->toThrow(PlanLimitExceededException::class, 'exceeds the maximum of 10 MB');
});

it('ignores non-active databases when measuring runtime size', function () {
    $tenant = tenant_with_plan(10, 10);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::PROVISIONING,
        'size_bytes' => 500 * 1_048_576,
    ]);

    expect(app(PlanLimitGuard::class)->totalOperationalSizeMb($tenant))->toBe(0.0)
        ->and(fn () => app(PlanLimitGuard::class)->assertUsageWithinLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});
