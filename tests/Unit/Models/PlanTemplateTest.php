<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Plan templates - forkable, inheritable, JSON limits
|--------------------------------------------------------------------------
|
| The contracts the schema change relies on. Each one is a behaviour that, once
| silently absent, only shows up later as a plan that cannot be cloned or a
| limit that nothing enforces - so they are asserted rather than assumed.
|
*/

use App\Enums\PlanLimit;
use App\Exceptions\StaleRecordException;
use App\Models\Central\Plan;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

/**
 * The central schema builder. `Schema::` alone would inspect the default
 * connection, which is not where the tenancy tables live in tests.
 */
function central_schema(): SchemaBuilder
{
    return DB::connection('central')->getSchemaBuilder();
}

it('gives every plan template a unique slug but not a unique name', function () {
    $first = Plan::factory()->create(['name' => 'Enterprise', 'slug' => 'enterprise']);
    $second = Plan::factory()->create(['name' => 'Enterprise', 'slug' => 'enterprise-acme']);

    // The old `name` unique index is what made forking a plan impossible.
    expect($second->name)->toBe($first->name)
        ->and(central_schema()->hasColumn('plans', 'slug'))->toBeTrue();
});

it('stores limits and features as json rather than as columns', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7],
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $fresh = $plan->fresh();

    expect($fresh->limits_json)->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7])
        ->and($fresh->features_json)->toBe(['reporting.export' => ['enabled' => true]]);
});

it('never creates the empty plan_tenant pivot the subscriptions table replaces', function () {
    // The pivot was specified in Step 2.3.1 but never written to by anything.
    // Rather than create-then-drop it, the schema simply never has it.
    expect(central_schema()->hasTable('plan_tenant'))->toBeFalse()
        ->and(central_schema()->hasTable('tenant_subscriptions'))->toBeTrue();
});

it('constrains subscriptions to real tenants and plans', function () {
    foreach (['tenant_subscriptions', 'subscription_extensions'] as $table) {
        expect(central_schema()->hasTable($table))->toBeTrue();
    }

    // The FKs that make history navigable.
    expect(central_schema()->getForeignKeys('tenant_subscriptions'))->not->toBeEmpty()
        ->and(central_schema()->getForeignKeys('subscription_extensions'))->not->toBeEmpty();
});

it('lets two templates share a name so one can be forked for a single tenant', function () {
    expect(fn () => Plan::factory()->create(['name' => 'Shared', 'slug' => 'a']))
        ->not->toThrow(Throwable::class);

    expect(fn () => Plan::factory()->create(['name' => 'Shared', 'slug' => 'b']))
        ->not->toThrow(Throwable::class);
});

it('refuses two templates to claim the same slug', function () {
    Plan::factory()->create(['slug' => 'enterprise']);

    expect(fn () => Plan::factory()->create(['slug' => 'enterprise']))
        ->toThrow(QueryException::class);
});

it('inherits limits a child does not restate', function () {
    $parent = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 10,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 500,
        ],
    ]);

    $child = Plan::factory()->inheriting($parent)->create([
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2],
    ]);

    // Its own declaration wins...
    expect($child->limit(PlanLimit::MAX_OPERATIONAL_DATABASES->value))->toBe(2)
        // ...and silence about a key means inherit, not zero.
        ->and($child->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value))->toBe(500);
});

it('inherits limits through a chain of more than one ancestor', function () {
    $grandparent = Plan::factory()->create([
        'limits_json' => [PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 999],
    ]);

    $parent = Plan::factory()->inheriting($grandparent)->create();
    $child = Plan::factory()->inheriting($parent)->create();

    expect($child->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value))->toBe(999);
});

it('survives an inheritance cycle instead of looping forever', function () {
    // A cycle is only reachable through a bad write, but it must degrade to a
    // truncated chain rather than hang the request.
    $a = Plan::factory()->create();
    $b = Plan::factory()->inheriting($a)->create();

    DB::connection('central')->table('plans')
        ->where('id', $a->id)
        ->update(['parent_id' => $b->id]);

    $chain = $a->fresh()->inheritanceChain();

    expect($chain)->toHaveCount(1)
        ->and($chain[0]->id)->toBe($b->id);
});

it('reports a template granted feature', function () {
    $plan = Plan::factory()->granting(['reporting.export'])->create();

    expect($plan->grants('reporting.export'))->toBeTrue()
        ->and($plan->grants('billing.invoices'))->toBeFalse();
});

it('lets a child deny a feature its parent grants', function () {
    $parent = Plan::factory()->granting(['reporting.export'])->create();

    $child = Plan::factory()->inheriting($parent)->create([
        'features_json' => ['reporting.export' => ['enabled' => false]],
    ]);

    expect($child->grants('reporting.export'))->toBeFalse();
});

it('inherits a feature grant a child stays silent about', function () {
    $parent = Plan::factory()->granting(['reporting.export'])->create();
    $child = Plan::factory()->inheriting($parent)->create();

    expect($child->grants('reporting.export'))->toBeTrue();
});

it('bumps the template version on every save', function () {
    $plan = Plan::factory()->create();

    expect($plan->version)->toBe(1);

    $plan->update(['description' => 'Revised']);

    expect($plan->fresh()->version)->toBe(2);
});

it('refuses a template save built on a stale version', function () {
    // Two admins editing the same template is exactly how a limit change gets
    // silently lost while a tenant's override is applied against it.
    $plan = Plan::factory()->create();

    $stale = Plan::query()->findOrFail($plan->id);
    $plan->update(['description' => 'First writer wins']);

    expect(fn () => $stale->saveWithVersion(1))
        ->toThrow(StaleRecordException::class);
});
it('returns the default for a limit nobody in the chain declares', function () {
    $plan = Plan::factory()->create();

    expect($plan->limit('nonexistent_limit', 42))->toBe(42);
});
