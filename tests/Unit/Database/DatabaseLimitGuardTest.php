<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DatabaseLimitGuard — the single authority on plan quota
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
use App\Models\Central\TenantSubscription;
use App\Services\Database\DatabaseLimitGuard;
use App\Services\Plans\SubscriptionManager;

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
    $root = config('tenancy.storage_path');
    Illuminate\Support\Facades\File::ensureDirectoryExists($root);
    $path = tempnam($root, 'quota');
    $file = fopen($path, 'c+b');
    ftruncate($file, $sizeMb * 1_048_576);
    fclose($file);

    return TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => $sizeMb * 1_048_576,
        'driver' => 'sqlite',
        'path' => $path,
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────
//  planFor()
// ─────────────────────────────────────────────────────────────────────────────

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('fails closed when the tenant has no subscription', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(App\Services\Plans\PlanResolver::class)->requireSubscription($tenant))
        ->toThrow(TenantException::class, 'No plan assigned');
});

// ─────────────────────────────────────────────────────────────────────────────
//  assertCanProvision() — creation time: count AND size
// ─────────────────────────────────────────────────────────────────────────────

it('enforces an overridden limit rather than the template default', function () {
    // The point of the resolver: enforcement must read the *effective* plan, so
    // a tenant who negotiated a higher cap is actually allowed to use it.
    $plan = Plan::factory()->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 1],
    ]);

    $tenant = Tenant::factory()->create();
    TenantSubscription::factory()->onPlan($plan)->forTenant($tenant)->create([
        'overrides_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3],
    ]);

    $tenant = $tenant->fresh();
    active_operational($tenant);
    active_operational($tenant);

    // Two active databases against a template cap of 1, but an override of 3.
    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);

    active_operational($tenant);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant->fresh()))
        ->toThrow(PlanLimitExceededException::class, 'maximum 3');
});

it('counts a live limit extension toward the cap', function () {
    $tenant = tenant_with_plan(1);
    active_operational($tenant);

    // At the cap of 1 with one database in use.
    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->toThrow(PlanLimitExceededException::class);

    // Through the manager, not a bare factory write: the manager is what
    // invalidates the resolver's memo, and a direct write would leave a stale
    // plan in place for the rest of the request.
    app(SubscriptionManager::class)->extendLimit(
        $tenant,
        PlanLimit::MAX_OPERATIONAL_DATABASES->value,
        2,
    );

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('refuses to provision for an expired subscription', function () {
    $tenant = tenant_with_plan(10);
    $tenant->currentSubscription()->update([
        'ends_at' => now()->subDay(),
        'grace_ends_at' => null,
    ]);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant->fresh()))
        ->toThrow(PlanLimitExceededException::class, 'expired');
});

it('still provisions inside a grace window', function () {
    $tenant = tenant_with_plan(10);
    $tenant->currentSubscription()->update([
        'ends_at' => now()->subDay(),
        'grace_ends_at' => now()->addDays(3),
    ]);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant->fresh()))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('reports a feature granted through an extension', function () {
    $tenant = tenant_with_plan(5);
    expect(app(App\Services\Plans\FeatureChecker::class)->allows($tenant, 'reporting.export'))->toBeFalse();

    app(SubscriptionManager::class)->extendFeature($tenant, 'reporting.export');

    expect(app(App\Services\Plans\FeatureChecker::class)->allows($tenant, 'reporting.export'))->toBeTrue();
});

it('allows a new database while the plan has room', function () {
    $tenant = tenant_with_plan(2);
    active_operational($tenant, 5);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks a new database when the plan count limit is reached', function () {
    $tenant = tenant_with_plan(1);
    active_operational($tenant);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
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

    expect(app(DatabaseLimitGuard::class)->activeOperationalCount($tenant))->toBe(1)
        ->and(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('never counts primary databases toward the operational count limit', function () {
    $tenant = tenant_with_plan(1);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'status' => DatabaseStatus::ACTIVE,
    ]);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks a new database when the total size limit is exceeded', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 11);

    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant))
        ->toThrow(PlanLimitExceededException::class, 'exceeds the maximum of 10 MB');
});

it('accounts for the projected size of the database being created', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 5);

    $guard = app(DatabaseLimitGuard::class);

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

    expect(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('rejects runtime usage that has grown past the size limit', function () {
    $tenant = tenant_with_plan(10, 10);
    active_operational($tenant, 25);

    expect(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))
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

    expect(app(DatabaseLimitGuard::class)->totalOperationalSizeMb($tenant))->toBe(0.0)
        ->and(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('enforces the per database cap using measured size and allows the exact boundary', function () {
    $tenant = tenant_with_plan(5);
    $tenant->currentPlan()->update(['limits_json' => ['max_operational_databases' => 5, 'max_database_size_mb' => 1, 'max_total_database_size_mb' => 100]]);
    $database = active_operational($tenant);
    $path = tempnam(sys_get_temp_dir(), 'quota');
    $database->update(['driver' => 'sqlite', 'path' => $path]);
    try {
        file_put_contents($path, str_repeat('x', 1_048_576));
        expect(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))->not->toThrow(PlanLimitExceededException::class);
        file_put_contents($path, 'x', FILE_APPEND);
        expect(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))
            ->toThrow(PlanLimitExceededException::class, 'per-database maximum of 1 MB');
        expect($database->fresh()->size_bytes)->toBe(1_048_577);
        app(SubscriptionManager::class)->extendLimit($tenant, 'max_database_size_mb', 1);
        expect(fn () => app(DatabaseLimitGuard::class)->assertUsageWithinLimits($tenant))->not->toThrow(PlanLimitExceededException::class);
    } finally {
        unlink($path);
    }
});

it('rejects a projected database larger than its individual allowance', function () {
    $tenant = tenant_with_plan(5);
    $tenant->currentSubscription()->update(['overrides_json' => ['max_database_size_mb' => 2]]);
    expect(fn () => app(DatabaseLimitGuard::class)->assertCanProvision($tenant, 3))
        ->toThrow(PlanLimitExceededException::class, 'per-database maximum of 2 MB');
});
